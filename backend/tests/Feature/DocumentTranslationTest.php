<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class DocumentTranslationTest extends TestCase
{
    use RefreshDatabase;

    private function createSampleDocx(string $paragraphText): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'test_docx_').'.docx';
        $zip = new ZipArchive();
        $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>'.htmlspecialchars($paragraphText, ENT_XML1).'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return new UploadedFile($tmpPath, 'sample.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    public function test_txt_document_can_be_translated_and_logged(): void
    {
        $file = UploadedFile::fake()->createWithContent('notes.txt', "Hello\n\nThank you");

        $response = $this->withHeader('X-Visitor-Id', 'doc-visitor-1')
            ->post('/api/translate/document', [
                'file' => $file,
                'source_lang' => 'en',
                'target_lang' => 'fr',
                'tone' => 'business',
            ]);

        $response->assertOk()
            ->assertHeader('X-Translation-Provider', 'demo')
            ->assertHeader('X-Demo-Mode', 'true');

        $this->assertStringContainsString('translated_notes.txt', (string) $response->headers->get('Content-Disposition'));
        $this->assertNotEmpty($response->streamedContent());

        $this->assertDatabaseHas('translation_logs', [
            'visitor_id' => 'doc-visitor-1',
            'type' => 'document',
            'file_extension' => 'txt',
            'target_lang' => 'fr',
            'tone' => 'business',
        ]);
    }

    public function test_docx_document_preserves_xml_styles_and_translates_paragraphs(): void
    {
        $file = $this->createSampleDocx('Hello');

        $response = $this->post('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'es',
            'tone' => 'formal',
        ]);

        $response->assertOk();
        $outTmp = tempnam(sys_get_temp_dir(), 'out_docx_').'.docx';
        file_put_contents($outTmp, $response->streamedContent());

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($outTmp) === true);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($outTmp);

        $this->assertIsString($xml);
        $this->assertStringContainsString('Heading1', $xml);
        $this->assertStringNotContainsString('>Hello<', $xml);

        $this->assertDatabaseHas('translation_logs', [
            'type' => 'document',
            'file_extension' => 'docx',
            'target_lang' => 'es',
        ]);
    }

    public function test_rejects_unsupported_file_extension(): void
    {
        $file = UploadedFile::fake()->create('report.pdf', 10, 'application/pdf');

        $this->postJson('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
        ])->assertStatus(422);
    }

    public function test_rejects_corrupt_docx_archive_cleanly(): void
    {
        $file = UploadedFile::fake()->createWithContent('broken.docx', 'not a real zip file');

        $this->postJson('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
        ])->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_rejects_non_utf8_txt_file_with_422(): void
    {
        $file = UploadedFile::fake()->createWithContent('latin1.txt', "\xFF\xFE\xC0\xAF invalid");

        $this->postJson('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'es',
            'tone' => 'formal',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    public function test_rejects_docx_with_doctype_declaration(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'test_doctype_').'.docx';
        $zip = new ZipArchive();
        $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe "boom">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Hi</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $file = new UploadedFile($tmpPath, 'xxe.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

        $this->postJson('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'es',
            'tone' => 'formal',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    public function test_docx_nested_paragraph_does_not_duplicate_text(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'test_nested_').'.docx';
        $zip = new ZipArchive();
        $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Hello</w:t></w:r><w:r><w:txbxContent><w:p><w:r><w:t>Thank you</w:t></w:r></w:p></w:txbxContent></w:r></w:p></w:body></w:document>');
        $zip->close();
        $file = new UploadedFile($tmpPath, 'nested.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

        $response = $this->post('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'es',
            'tone' => 'formal',
        ]);

        $response->assertOk();
        $outTmp = tempnam(sys_get_temp_dir(), 'out_nested_').'.docx';
        file_put_contents($outTmp, $response->streamedContent());
        $outZip = new ZipArchive();
        $outZip->open($outTmp);
        $xml = $outZip->getFromName('word/document.xml');
        $outZip->close();
        @unlink($outTmp);

        $this->assertStringContainsString('Buenos días', (string) $xml);
        $this->assertStringContainsString('Muchas gracias', (string) $xml);
        $this->assertSame(1, substr_count((string) $xml, 'Muchas gracias'));
    }
}
