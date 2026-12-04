<?php
declare(strict_types=1);

namespace Multiempresa\Perfex;

use Multiempresa\Application\Installation;

/** Native sidebar shortcuts and search. The switch is authorized again on submission. */
final class CompanySelector
{
    public static function render(
        string $assets,
        string $name,
        string $organization,
        string $action,
        string $searchUrl,
        string $csrfName,
        string $csrf,
        array $recent,
        ?array $primary,
        string $current,
        bool $configuration = false,
        string $central = '',
        array $shortcut = []
    ): void {
        $e = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $version = Version::current();
        include dirname(__DIR__, 2).'/views/company_selector.php';
    }

    private static function icon(string $kind = 'building'): string
    {
        $path = match ($kind) {
            'check'=>'<path d="m5 12 4 4L19 6"/>',
            'chevron'=>'<path d="m6 9 6 6 6-6"/>',
            'next'=>'<path d="m9 6 6 6-6 6"/>',
            'search'=>'<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/>',
            default=>'<path d="M4 21V3h12v18M16 9h4v12M2 21h20M9 21v-4h2v4M7 7h1m4 0h1M7 11h1m4 0h1M7 15h1m4 0h1"/>',
        };
        return '<svg class="pme-company-symbol" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$path.'</svg>';
    }

    private static function shortcut(array $company, string $current, string $action, string $csrfName, string $csrf): void
    {
        $id = $company['id'];
        $selected = $id === $current;
        $e = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<li'.($id === Installation::ID ? '' : ' data-pme-recent').'><form action="'.$e($action).'" method="post"><input type="hidden" name="'.$e($csrfName).'" value="'.$e($csrf).'">'
            .'<button type="submit" class="pme-company-option" name="company_id" value="'.$e($id).'"'.($selected ? ' disabled aria-current="true"' : '').'>'
            .self::icon($selected ? 'check' : 'building').'<span>'.$e($company['name']).'</span></button></form></li>';
    }
}
