import { usePage } from '@inertiajs/react';
import { BrandLogo, useHasLogo } from '@/components/brand-logo';

export default function AppLogo() {
    const { name } = usePage().props;
    const hasLogo = useHasLogo();

    // An uploaded logo stands on its own; the built-in mark needs the tinted
    // tile behind it to read as a logo at all.
    if (hasLogo) {
        return (
            <>
                <BrandLogo className="h-8 w-auto max-w-8 shrink-0 object-contain" />
                <div className="ml-1 grid flex-1 text-left text-sm">
                    <span className="mb-0.5 truncate leading-tight font-semibold">
                        {name}
                    </span>
                </div>
            </>
        );
    }

    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
                <BrandLogo fallbackClassName="size-5 fill-current text-white dark:text-black" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}
