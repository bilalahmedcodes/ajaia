import { cn } from '@/lib/utils';
import Placeholder from '@tiptap/extension-placeholder';
import { EditorContent, useEditor, useEditorState, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    Heading1,
    Heading2,
    Heading3,
    Italic,
    List,
    ListOrdered,
    Pilcrow,
    Quote,
    Redo2,
    Strikethrough,
    Underline as UnderlineIcon,
    Undo2,
    type LucideIcon,
} from 'lucide-react';
import { useEffect } from 'react';

interface RichTextEditorProps {
    content: string;
    editable: boolean;
    onChange?: (html: string) => void;
}

export function RichTextEditor({ content, editable, onChange }: RichTextEditorProps) {
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                heading: { levels: [1, 2, 3] },
                link: false,
            }),
            Placeholder.configure({ placeholder: 'Start writing…' }),
        ],
        content,
        editable,
        editorProps: {
            attributes: { class: 'doc-content', 'aria-label': 'Document body' },
        },
        // Only real user edits count. Tiptap also emits "update" for non-content
        // events (e.g. setEditable), which previously triggered a spurious save on
        // page load — bumping the version and 403-ing for viewers.
        onUpdate: ({ editor, transaction }) => {
            if (!editor.isEditable || !transaction.docChanged) return;
            onChange?.(editor.getHTML());
        },
    });

    useEffect(() => {
        editor?.setEditable(editable, false); // false = don't emit an update event
    }, [editor, editable]);

    return (
        <div className="flex flex-1 flex-col">
            {editable && editor && <Toolbar editor={editor} />}
            <div className="mx-auto w-full max-w-3xl flex-1 px-6 py-8 sm:px-10">
                <EditorContent editor={editor} />
            </div>
        </div>
    );
}

function Toolbar({ editor }: { editor: Editor }) {
    // Subscribe only to the bits of state the toolbar renders.
    const s = useEditorState({
        editor,
        selector: ({ editor: e }) => ({
            bold: e.isActive('bold'),
            italic: e.isActive('italic'),
            underline: e.isActive('underline'),
            strike: e.isActive('strike'),
            paragraph: e.isActive('paragraph'),
            h1: e.isActive('heading', { level: 1 }),
            h2: e.isActive('heading', { level: 2 }),
            h3: e.isActive('heading', { level: 3 }),
            bullet: e.isActive('bulletList'),
            ordered: e.isActive('orderedList'),
            quote: e.isActive('blockquote'),
            canUndo: e.can().undo(),
            canRedo: e.can().redo(),
        }),
    });

    const chain = () => editor.chain().focus();

    return (
        <div
            role="toolbar"
            aria-label="Formatting"
            className="bg-background/95 sticky top-0 z-10 flex flex-wrap items-center gap-0.5 border-b px-3 py-1.5 backdrop-blur"
        >
            <Btn icon={Undo2} label="Undo (Ctrl+Z)" disabled={!s.canUndo} onClick={() => chain().undo().run()} />
            <Btn icon={Redo2} label="Redo (Ctrl+Shift+Z)" disabled={!s.canRedo} onClick={() => chain().redo().run()} />
            <Sep />
            <Btn icon={Pilcrow} label="Normal text" active={s.paragraph} onClick={() => chain().setParagraph().run()} />
            <Btn icon={Heading1} label="Heading 1" active={s.h1} onClick={() => chain().toggleHeading({ level: 1 }).run()} />
            <Btn icon={Heading2} label="Heading 2" active={s.h2} onClick={() => chain().toggleHeading({ level: 2 }).run()} />
            <Btn icon={Heading3} label="Heading 3" active={s.h3} onClick={() => chain().toggleHeading({ level: 3 }).run()} />
            <Sep />
            <Btn icon={Bold} label="Bold (Ctrl+B)" active={s.bold} onClick={() => chain().toggleBold().run()} />
            <Btn icon={Italic} label="Italic (Ctrl+I)" active={s.italic} onClick={() => chain().toggleItalic().run()} />
            <Btn icon={UnderlineIcon} label="Underline (Ctrl+U)" active={s.underline} onClick={() => chain().toggleUnderline().run()} />
            <Btn icon={Strikethrough} label="Strikethrough" active={s.strike} onClick={() => chain().toggleStrike().run()} />
            <Sep />
            <Btn icon={List} label="Bulleted list" active={s.bullet} onClick={() => chain().toggleBulletList().run()} />
            <Btn icon={ListOrdered} label="Numbered list" active={s.ordered} onClick={() => chain().toggleOrderedList().run()} />
            <Btn icon={Quote} label="Quote" active={s.quote} onClick={() => chain().toggleBlockquote().run()} />
        </div>
    );
}

function Btn({ icon: Icon, label, active, disabled, onClick }: { icon: LucideIcon; label: string; active?: boolean; disabled?: boolean; onClick: () => void }) {
    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            aria-pressed={active}
            disabled={disabled}
            onMouseDown={(e) => e.preventDefault()} // keep editor selection
            onClick={onClick}
            className={cn(
                'text-muted-foreground hover:bg-accent hover:text-foreground inline-flex size-8 items-center justify-center rounded-md transition-colors disabled:pointer-events-none disabled:opacity-40',
                active && 'bg-accent text-foreground',
            )}
        >
            <Icon className="size-4" />
        </button>
    );
}

function Sep() {
    return <span aria-hidden className="bg-border mx-1 h-5 w-px" />;
}
