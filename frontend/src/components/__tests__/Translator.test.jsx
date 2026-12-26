import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import TextTranslator from '../TextTranslator';
import DocumentTranslator from '../DocumentTranslator';
import * as api from '../../api/client';

vi.mock('../../api/client', () => ({
  translateText: vi.fn(),
  translateDocument: vi.fn(),
}));

describe('TextTranslator', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    delete window.SpeechRecognition;
    delete window.webkitSpeechRecognition;
  });

  it('swaps source and target languages and text cleanly even when empty', () => {
    const setSourceLang = vi.fn();
    const setTargetLang = vi.fn();
    render(
      <TextTranslator
        sourceLang="en"
        setSourceLang={setSourceLang}
        targetLang="km"
        setTargetLang={setTargetLang}
        tone="formal"
        setTone={vi.fn()}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /swap languages/i }));
    expect(setSourceLang).toHaveBeenCalledWith('km');
    expect(setTargetLang).toHaveBeenCalledWith('en');
  });

  it('sends selected tone and languages to translateText API and displays result', async () => {
    api.translateText.mockResolvedValue({
      translated_text: 'សួស្តី',
      provider: 'demo',
      demo_mode: true,
    });

    render(
      <TextTranslator
        sourceLang="en"
        setSourceLang={vi.fn()}
        targetLang="km"
        setTargetLang={vi.fn()}
        tone="business"
        setTone={vi.fn()}
      />
    );

    fireEvent.change(screen.getByPlaceholderText(/enter text to translate/i), {
      target: { value: 'Hello' },
    });
    fireEvent.click(screen.getByRole('button', { name: /^translate$/i }));

    await waitFor(() => {
      expect(api.translateText).toHaveBeenCalledWith({
        text: 'Hello',
        source_lang: 'en',
        target_lang: 'km',
        tone: 'business',
      });
      expect(screen.getByDisplayValue('សួស្តី')).toBeInTheDocument();
    });
  });

  it('disables microphone button gracefully when SpeechRecognition is unsupported', () => {
    render(
      <TextTranslator
        sourceLang="en"
        setSourceLang={vi.fn()}
        targetLang="km"
        setTargetLang={vi.fn()}
        tone="formal"
        setTone={vi.fn()}
      />
    );

    const micBtn = screen.getByRole('button', { name: /voice input/i });
    expect(micBtn).toBeDisabled();
  });
});

describe('DocumentTranslator', () => {
  it('shows validation error when a non-txt/docx file is chosen', () => {
    render(
      <DocumentTranslator
        sourceLang="en"
        setSourceLang={vi.fn()}
        targetLang="km"
        setTargetLang={vi.fn()}
        tone="formal"
        setTone={vi.fn()}
      />
    );

    const input = screen.getByLabelText(/upload document/i);
    const badFile = new File(['abc'], 'bad.pdf', { type: 'application/pdf' });
    fireEvent.change(input, { target: { files: [badFile] } });

    expect(screen.getByText(/only \.txt and \.docx/i)).toBeInTheDocument();
  });
});
