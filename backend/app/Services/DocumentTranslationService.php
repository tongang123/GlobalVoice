<?php

namespace App\Services;

use App\Services\Translation\TranslationManager;
use App\Services\Translation\TranslationProviderInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

class DocumentTranslationService
{
    private const MAX_BATCH_CHARS = 3000;

    private const MAX_BATCH_ITEMS = 25;

    private const MAX_DOCX_XML_BYTES = 20 * 1024 * 1024;

    public function __construct(
        private readonly TranslationManager $translationManager,
    ) {}

    /**
     * @return array{path: string, download_name: string, mime: string, extension: string, char_count: int, provider: string, demo_mode: bool}
     */
    public function translateFile(UploadedFile $file, string $sourceLang, string $targetLang, string $tone): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $driver = $this->translationManager->driver();

        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeBase = preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalName) ?: 'document';
        $downloadName = "translated_{$safeBase}.{$extension}";

        return match ($extension) {
            'txt' => $this->translateTxt($file, $driver, $sourceLang, $targetLang, $tone, $downloadName),
            'docx' => $this->translateDocx($file, $driver, $sourceLang, $targetLang, $tone, $downloadName),
            default => throw ValidationException::withMessages([
                'file' => ['Only .txt and .docx files are supported.'],
            ]),
        };
    }

    private function translateTxt(
        UploadedFile $file,
        TranslationProviderInterface $driver,
        string $sourceLang,
        string $targetLang,
        string $tone,
        string $downloadName,
    ): array {
        $content = file_get_contents($file->getRealPath());
        if ($content === false) {
            throw ValidationException::withMessages(['file' => ['Unable to read the uploaded text file.']]);
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded .txt file must be valid UTF-8 encoded text.'],
            ]);
        }

        $charCount = mb_strlen($content);
        $paragraphs = preg_split('/(\R{2,})/', $content, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$content];

        $textsToTranslate = [];
        $textIndexes = [];

        foreach ($paragraphs as $idx => $part) {
            if ($idx % 2 === 0 && trim($part) !== '') {
                $textsToTranslate[] = $part;
                $textIndexes[] = $idx;
            }
        }

        if ($textsToTranslate !== [] && $sourceLang !== $targetLang) {
            $translated = $this->translateInBatches($driver, $textsToTranslate, $sourceLang, $targetLang, $tone);
            foreach ($textIndexes as $i => $partIdx) {
                $paragraphs[$partIdx] = $translated[$i] ?? $paragraphs[$partIdx];
            }
        }

        $baseTmp = tempnam(sys_get_temp_dir(), 'trans_txt_');
        $outPath = $baseTmp.'.txt';
        @unlink($baseTmp);
        file_put_contents($outPath, implode('', $paragraphs));

        return [
            'path' => $outPath,
            'download_name' => $downloadName,
            'mime' => 'text/plain; charset=UTF-8',
            'extension' => 'txt',
            'char_count' => $charCount,
            'provider' => $driver->name(),
            'demo_mode' => $driver->isDemo(),
        ];
    }

    private function translateDocx(
        UploadedFile $file,
        TranslationProviderInterface $driver,
        string $sourceLang,
        string $targetLang,
        string $tone,
        string $downloadName,
    ): array {
        $baseTmp = tempnam(sys_get_temp_dir(), 'trans_docx_');
        $outPath = $baseTmp.'.docx';
        @unlink($baseTmp);
        if (! copy($file->getRealPath(), $outPath)) {
            @unlink($outPath);
            throw ValidationException::withMessages(['file' => ['Unable to process the uploaded .docx file.']]);
        }

        $zip = new ZipArchive();
        $opened = false;
        try {
            if ($zip->open($outPath) !== true) {
                throw ValidationException::withMessages([
                    'file' => ['The uploaded .docx file is not a valid Word document archive.'],
                ]);
            }
            $opened = true;

            $stat = $zip->statName('word/document.xml');
            if ($stat === false) {
                throw ValidationException::withMessages([
                    'file' => ['The uploaded .docx file is missing word/document.xml.'],
                ]);
            }

            if (($stat['size'] ?? 0) > self::MAX_DOCX_XML_BYTES) {
                throw ValidationException::withMessages([
                    'file' => ['The uploaded .docx XML content exceeds the maximum safe size limit.'],
                ]);
            }

            $xmlContent = $zip->getFromName('word/document.xml');
            if ($xmlContent === false) {
                throw ValidationException::withMessages([
                    'file' => ['The uploaded .docx file is missing word/document.xml.'],
                ]);
            }

            if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $xmlContent) === 1) {
                throw ValidationException::withMessages([
                    'file' => ['The uploaded .docx contains disallowed XML declarations.'],
                ]);
            }

            $dom = new DOMDocument('1.0', 'UTF-8');
            $previousErrors = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($xmlContent, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);

            if (! $loaded) {
                throw ValidationException::withMessages([
                    'file' => ['The uploaded .docx document XML could not be parsed.'],
                ]);
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $paragraphs = $xpath->query('//w:p');
            $paragraphNodes = [];
            $paragraphTexts = [];
            $charCount = 0;

            if ($paragraphs !== false) {
                foreach ($paragraphs as $paragraph) {
                    $textNodes = $xpath->query('.//w:t', $paragraph);
                    if ($textNodes === false || $textNodes->length === 0) {
                        continue;
                    }

                    $combined = '';
                    $nodes = [];
                    foreach ($textNodes as $tNode) {
                        // Skip <w:t> nodes belonging to nested <w:p> (e.g. text boxes)
                        $ancestor = $tNode->parentNode;
                        while ($ancestor !== null && $ancestor !== $paragraph) {
                            if ($ancestor->localName === 'p' && $ancestor->namespaceURI === 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') {
                                $ancestor = null;
                                break;
                            }
                            $ancestor = $ancestor->parentNode;
                        }
                        if ($ancestor !== $paragraph) {
                            continue;
                        }

                        $combined .= $tNode->nodeValue;
                        $nodes[] = $tNode;
                    }

                    if ($nodes === [] || trim($combined) === '') {
                        continue;
                    }

                    $charCount += mb_strlen($combined);
                    $paragraphNodes[] = $nodes;
                    $paragraphTexts[] = $combined;
                }
            }

            if ($paragraphTexts !== [] && $sourceLang !== $targetLang) {
                $translated = $this->translateInBatches($driver, $paragraphTexts, $sourceLang, $targetLang, $tone);

                foreach ($paragraphNodes as $idx => $nodes) {
                    $translatedText = $translated[$idx] ?? $paragraphTexts[$idx];
                    $firstNode = $nodes[0];
                    $firstNode->nodeValue = '';
                    $firstNode->appendChild($dom->createTextNode($translatedText));

                    if ($firstNode instanceof DOMElement) {
                        $firstNode->setAttribute('xml:space', 'preserve');
                    }

                    for ($j = 1, $total = count($nodes); $j < $total; $j++) {
                        $nodes[$j]->nodeValue = '';
                    }
                }

                $updatedXml = $dom->saveXML();
                if ($updatedXml !== false) {
                    $zip->addFromString('word/document.xml', $updatedXml);
                }
            }

            $zip->close();
            $opened = false;

            return [
                'path' => $outPath,
                'download_name' => $downloadName,
                'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'extension' => 'docx',
                'char_count' => $charCount,
                'provider' => $driver->name(),
                'demo_mode' => $driver->isDemo(),
            ];
        } catch (Throwable $e) {
            if ($opened) {
                $zip->close();
            }
            @unlink($outPath);
            throw $e;
        }
    }

    /**
     * @param  list<string>  $texts
     * @return list<string>
     */
    private function translateInBatches(
        TranslationProviderInterface $driver,
        array $texts,
        string $sourceLang,
        string $targetLang,
        string $tone,
    ): array {
        $results = [];
        $batch = [];
        $batchChars = 0;

        foreach ($texts as $item) {
            $len = mb_strlen($item);
            if ($batch !== [] && ($batchChars + $len > self::MAX_BATCH_CHARS || count($batch) >= self::MAX_BATCH_ITEMS)) {
                array_push($results, ...$driver->translateBatch($batch, $sourceLang, $targetLang, $tone));
                $batch = [];
                $batchChars = 0;
            }
            $batch[] = $item;
            $batchChars += $len;
        }

        if ($batch !== []) {
            array_push($results, ...$driver->translateBatch($batch, $sourceLang, $targetLang, $tone));
        }

        return $results;
    }
}
