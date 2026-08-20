import { router } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    /** Current value as the server sees it. */
    value: string;
    placeholder: string;
    /** Other query parameters to preserve alongside the search term. */
    params?: Record<string, string | number | null | undefined>;
    /** Props to refetch. Limiting this keeps the round trip small. */
    only?: string[];
    className?: string;
};

const DEBOUNCE_MS = 300;

/**
 * Search box that queries as you type.
 *
 * Keystrokes are debounced and sent as a partial reload, so the table updates
 * without a full page visit and without the input losing focus. Inertia
 * cancels an in-flight request when the next one starts, which is what stops
 * a slow early response from overwriting a newer one.
 */
export function LiveSearch({
    value,
    placeholder,
    params = {},
    only = ['rows', 'filters'],
    className,
}: Props) {
    const [term, setTerm] = useState(value);
    const [searching, setSearching] = useState(false);

    // The first render must not fire a request, and neither should a value
    // that merely came back from the server unchanged.
    const typed = useRef(false);
    const lastSent = useRef(value);

    useEffect(() => {
        if (!typed.current || term === lastSent.current) {
            return;
        }

        const timer = setTimeout(() => {
            lastSent.current = term;

            router.get(
                window.location.pathname,
                { ...params, search: term || undefined },
                {
                    only,
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    onStart: () => setSearching(true),
                    onFinish: () => setSearching(false),
                },
            );
        }, DEBOUNCE_MS);

        return () => clearTimeout(timer);
        // `params` and `only` are recreated each render by the caller, so
        // depending on them would restart the timer on every keystroke.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [term]);

    const clear = () => {
        typed.current = true;
        setTerm('');
    };

    return (
        <div className={`relative ${className ?? 'max-w-xs'}`}>
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />

            <Input
                type="search"
                value={term}
                placeholder={placeholder}
                aria-label={placeholder}
                onChange={(e) => {
                    typed.current = true;
                    setTerm(e.target.value);
                }}
                className="pl-9 [&::-webkit-search-cancel-button]:appearance-none"
            />

            <span className="absolute top-1/2 right-2.5 flex -translate-y-1/2 items-center">
                {searching ? (
                    <Spinner className="size-4 text-muted-foreground" />
                ) : (
                    term !== '' && (
                        <button
                            type="button"
                            onClick={clear}
                            aria-label="Clear search"
                            className="rounded p-0.5 text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <X className="size-4" />
                        </button>
                    )
                )}
            </span>
        </div>
    );
}
