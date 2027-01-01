import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

type Table = { currency: string; sources: string[]; months: { name: string; cells: string[]; total: string }[]; cells: string[]; total: string };

export default function MoneyReport({ year, tables }: { year: number; tables: Table[] }) {
    return (
        <div className="grid gap-6">
            <Head title={__('Money')} />
            <div className="flex flex-wrap items-center gap-2">
                <div className="me-auto">
                    <h1 className="text-2xl font-bold">{__('Money')} · {year}</h1>
                    <p className="text-muted-foreground text-sm">{__('What came in, refunds taken off. Test payments are left out.')}</p>
                </div>
                <Button asChild variant="outline"><Link href={`/admin/money?year=${year - 1}`}>{year - 1}</Link></Button>
                {year < new Date().getFullYear() && <Button asChild variant="outline"><Link href={`/admin/money?year=${year + 1}`}>{year + 1}</Link></Button>}
                <Button asChild><a href={`/admin/money/download?year=${year}`}>{__('Download (spreadsheet)')}</a></Button>
            </div>
            {tables.length === 0 && <p className="text-muted-foreground">{__('Nothing came in this year.')}</p>}
            {tables.map((table) => (
                <div key={table.currency} className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className="p-3 text-start">{__('Month')}</th>
                                {table.sources.map((one) => <th key={one} className="p-3 text-end">{one}</th>)}
                                <th className="p-3 text-end">{__('Total')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {table.months.map((month) => (
                                <tr key={month.name} className="border-b">
                                    <th className="p-3 text-start font-medium">{month.name}</th>
                                    {month.cells.map((cell, index) => <td key={index} className="p-3 text-end tabular-nums">{cell}</td>)}
                                    <td className="p-3 text-end font-semibold tabular-nums">{month.total}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="font-semibold">
                                <th className="p-3 text-start">{__('Year')}</th>
                                {table.cells.map((cell, index) => <td key={index} className="p-3 text-end tabular-nums">{cell}</td>)}
                                <td className="p-3 text-end tabular-nums">{table.total}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            ))}
        </div>
    );
}
