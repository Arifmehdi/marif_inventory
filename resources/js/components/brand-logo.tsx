import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useAppearance } from '@/hooks/use-appearance';

type Props = {
    /**
     * Which background this sits on. "auto" follows the active theme; the
     * others force a variant, for surfaces that are always one colour — the
     * sign-in panel is dark even in light mode.
     */
    on?: 'auto' | 'light' | 'dark';
    className?: string;
    /** Fallback mark styling when no logo has been uploaded. */
    fallbackClassName?: string;
};

/**
 * The company logo, choosing between the light and dark uploads.
 *
 * Falls back to the other variant when only one is set, and to the built-in
 * mark when neither is — so the interface never renders an empty space where
 * the branding should be.
 */
export function BrandLogo({
    on = 'auto',
    className = 'h-8 w-auto max-w-[10rem] object-contain',
    fallbackClassName = 'size-5 fill-current',
}: Props) {
    const { branding, name } = usePage().props;
    const { resolvedAppearance } = useAppearance();

    const surface = on === 'auto' ? resolvedAppearance : on;

    const preferred =
        surface === 'dark' ? branding?.logoDark : branding?.logoLight;
    const fallback =
        surface === 'dark' ? branding?.logoLight : branding?.logoDark;

    const src = preferred ?? fallback ?? null;

    if (!src) {
        return <AppLogoIcon className={fallbackClassName} />;
    }

    return <img src={src} alt={name} className={className} />;
}

/** True when at least one logo has been uploaded. */
export function useHasLogo(): boolean {
    const { branding } = usePage().props;

    return Boolean(branding?.logoLight || branding?.logoDark);
}
