import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

export function Modal({ open, onClose, title, description, children, wide = false }: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: string | null;
    children?: React.ReactNode;
    wide?: boolean;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className={'max-h-[90vh] overflow-y-auto ' + (wide ? 'sm:max-w-3xl' : '')}>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription className={description ? '' : 'sr-only'}>{description || title}</DialogDescription>
                </DialogHeader>
                {children}
            </DialogContent>
        </Dialog>
    );
}

export function Confirm({ open, onClose, onYes, title, question, danger }: {
    open: boolean;
    onClose: () => void;
    onYes: () => void;
    title: string;
    question: string;
    danger?: boolean;
}) {
    return (
        <Modal open={open} onClose={onClose} title={title} description={question}>
            <div className="flex justify-end gap-2">
                <Button variant="outline" onClick={onClose}>{__('Cancel')}</Button>
                <Button variant={danger ? 'destructive' : 'default'} onClick={() => { onClose(); onYes(); }}>{title}</Button>
            </div>
        </Modal>
    );
}
