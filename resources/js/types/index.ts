export type Field = {
    name: string;
    label: string;
    type: 'text' | 'email' | 'password' | 'number' | 'url' | 'textarea' | 'select' | 'multiselect' | 'toggle' | 'datetime' | 'note' | 'person';
    /** For a person: where to search, and what to send. */
    search?: string;
    pick?: 'id' | 'email';
    options: { value: string; label: string }[];
    /** Choices sent once for the whole screen, by this name. */
    list?: string;
    help: string | null;
    hideWhen: string | null;
};

export type Action = {
    label: string;
    url?: string;
    method?: 'post' | 'put' | 'delete';
    fields?: Field[];
    values?: Record<string, string | number | boolean | string[]>;
    confirm?: string | null;
    heading?: string | null;
    submit?: string | null;
    danger?: boolean;
    href?: string;
    newTab?: boolean;
    /** Text the button puts on the clipboard. */
    copy?: string;
};

export type MenuGroup = { label: string | null; items: { label: string; url: string; icon: string }[] };

export type Shared = {
    appName: string;
    canRegister: boolean;
    memberNumbers: boolean;
    copy: boolean;
    owner: boolean;
    user: { id: number; name: string; email: string; twoStep: boolean } | null;
    menu: MenuGroup[];
    sites: { id: number; name: string; url: string }[];
    locale: string;
    languages: Record<string, string>;
    words: Record<string, string>;
    notice: { id: string; type: 'success' | 'error'; title: string; body: string | null; sticky: boolean; copy: string | null } | null;
    status: string | null;
};
