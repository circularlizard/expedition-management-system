import React, { useState } from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, act } from '@testing-library/react';
import { RichTextEditor } from '../../resources/js/admin/expedition-board/RichTextEditor';

describe('RichTextEditor TinyMCE integration', () => {
    let listeners: Record<string, Array<() => void>>;
    let editorContent: string;
    let setContentSpy: ReturnType<typeof vi.fn>;
    let initializedPlugins: string;

    beforeEach(() => {
        listeners = {};
        editorContent = '<p>Initial text</p>';
        initializedPlugins = '';
        setContentSpy = vi.fn((next: string) => {
            editorContent = next;
        });

        const mockEditor = {
            getContent: () => editorContent,
            setContent: setContentSpy,
            insertContent: vi.fn((t: string) => {
                editorContent += t;
            }),
            addButton: vi.fn(),
            on: (events: string, cb: () => void) => {
                events.split(/\s+/).forEach((ev) => {
                    if (!listeners[ev]) listeners[ev] = [];
                    listeners[ev].push(cb);
                });
            },
        };

        (window as any).tinymce = {
            get: () => mockEditor,
        };
        (window as any).wp = {
            editor: {
                initialize: (_id: string, cfg: any) => {
                    initializedPlugins = cfg?.tinymce?.plugins || '';
                    cfg?.tinymce?.setup?.(mockEditor);
                    (listeners['init'] || []).forEach((cb) => cb());
                },
                remove: vi.fn(),
            },
        };
    });

    afterEach(() => {
        delete (window as any).tinymce;
        delete (window as any).wp;
        delete (window as any).wpLink;
        document.body.innerHTML = '';
    });

    it('does not call editor.setContent when typing updates parent value (prevents cursor jump)', () => {
        const Harness: React.FC = () => {
            const [val, setVal] = useState('<p>Initial text</p>');
            return <RichTextEditor value={val} onChange={setVal} />;
        };

        render(<Harness />);
        setContentSpy.mockClear();

        // Simulate user typing in TinyMCE
        act(() => {
            editorContent = '<p>Initial text edited</p>';
            (listeners['keyup'] || []).forEach((cb) => cb());
        });

        // setContent must NOT be called for changes emitted by the editor itself
        expect(setContentSpy).not.toHaveBeenCalled();
    });

    it('calls editor.setContent when value changes externally', () => {
        const { rerender } = render(<RichTextEditor value="<p>First</p>" onChange={vi.fn()} />);
        setContentSpy.mockClear();

        rerender(<RichTextEditor value="<p>Second</p>" onChange={vi.fn()} />);
        expect(setContentSpy).toHaveBeenCalledWith('<p>Second</p>');
    });

    it('uses link fallback when #wp-link-wrap is absent and wplink when present', () => {
        const { unmount } = render(<RichTextEditor value="<p>Body</p>" onChange={vi.fn()} />);
        expect(initializedPlugins).toContain('link');
        expect(initializedPlugins).not.toContain('wplink');
        unmount();

        const wrap = document.createElement('div');
        wrap.id = 'wp-link-wrap';
        document.body.appendChild(wrap);
        (window as any).wpLink = { open: vi.fn() };

        render(<RichTextEditor value="<p>Body</p>" onChange={vi.fn()} />);
        expect(initializedPlugins).toContain('wordpress wplink');
    });
});
