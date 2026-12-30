import { Row, Toggle } from '@/components/field';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

/** Whether something sold opens the video library, and for how long afterwards. */
export function LibraryFields({ on, months, label, errors, onChange }: {
    on: boolean; months: number | string; label: string; errors: Record<string, string>;
    onChange: (change: { library?: boolean; library_months?: number | string }) => void;
}) {
    return (
        <>
            <Toggle label={__('Includes the video library')} checked={on} onChange={(library) => onChange({ library })} />
            {on && (
                <Row label={label} htmlFor="library_months" help={__('Leave empty to keep it open for good.')} error={errors.library_months}>
                    <Input id="library_months" type="number" min={0} max={600} value={months} onChange={(e) => onChange({ library_months: e.target.value })} />
                </Row>
            )}
        </>
    );
}
