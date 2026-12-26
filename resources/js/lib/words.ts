// The wording of the screens. Write __('English text') with a literal string, so the
// Translations screen finds it; the server sends the reader's language with each page.
let words: Record<string, string> = {};

export function setWords(next: Record<string, string>) {
    words = next;
}

export function __(english: string, replace: Record<string, string | number> = {}): string {
    let text = words[english] ?? english;

    for (const [name, value] of Object.entries(replace)) {
        text = text.replaceAll(':' + name, String(value));
    }

    return text;
}
