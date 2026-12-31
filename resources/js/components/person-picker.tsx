import { useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Person = { id: number; name: string; email: string };

/**
 * Finds an account by name or email. `pick` says what is handed back: the id, or the email
 * (which may then also be typed in full).
 */
export function PersonPicker({ id, search, pick, value, onChange }: {
    id: string;
    search: string;
    pick: 'id' | 'email';
    value: string;
    onChange: (value: string) => void;
}) {
    const [term, setTerm] = useState('');
    const [chosen, setChosen] = useState<Person | null>(null);
    const [found, setFound] = useState<Person[] | null>(null);

    // Emptied from outside, as after adding someone.
    useEffect(() => {
        if (value || (!chosen && pick === 'id')) return;

        setChosen(null);
        setTerm('');
    }, [value]);

    useEffect(() => {
        setFound(null);
        if (chosen || term.trim().length < 2) return;

        let late = false;
        const timer = setTimeout(() => {
            api<Person[]>(`${search}?q=${encodeURIComponent(term.trim())}`)
                .then((people) => { if (!late) setFound(people); })
                .catch(() => { if (!late) setFound([]); });
        }, 250);

        return () => { late = true; clearTimeout(timer); };
    }, [term, chosen]);

    const choose = (person: Person) => {
        setChosen(person);
        setTerm(`${person.name} · ${person.email}`);
        onChange(pick === 'id' ? String(person.id) : person.email);
    };

    return (
        <div className="grid gap-1">
            <Input id={id} type="search" autoComplete="off" required value={term} placeholder={__('Search by name or email')} aria-label={__('Search by name or email')}
                onChange={(event) => { setTerm(event.target.value); setChosen(null); onChange(pick === 'email' ? event.target.value.trim() : ''); }}
                onKeyDown={(event) => { if (event.key === 'Enter' && found?.length) { event.preventDefault(); choose(found[0]); } }} />
            {found && (
                <ul className="border-input grid max-h-56 overflow-y-auto rounded-md border p-1">
                    {found.length === 0 && <li className="text-muted-foreground px-2 py-1 text-sm">{__('No account matches.')}</li>}
                    {found.map((person) => (
                        <li key={person.id}>
                            <button type="button" className="hover:bg-accent w-full rounded px-2 py-1.5 text-start text-sm" onClick={() => choose(person)}>
                                {person.name} <span className="text-muted-foreground break-all">{person.email}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
