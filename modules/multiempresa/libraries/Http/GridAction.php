<?php

declare(strict_types=1);

namespace Multiempresa\Http;

final class GridAction
{
    public static function render(string $label, string $icon, array $attributes = [], string $tag = 'button', bool $danger = false): string
    {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($tag === 'button') {
            $attributes += ['type'=>'button'];
        }
        $class = 'btn btn-default btn-sm pme-grid-action'.($danger ? ' pme-danger-text' : '');
        $attributes = ['class'=>$class, 'title'=>$label, 'aria-label'=>$label] + $attributes;
        $html = '<'.$tag;
        foreach ($attributes as $name=>$value) {
            if ($value !== false) {
                $html .= ' '.$name.($value === true ? '' : '="'.$escape((string)$value).'"');
            }
        }
        $glyph = $icon === 'trash'
            ? '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h10M6 4V2.5h4V4M4.5 4l.65 9.5h5.7L11.5 4M7 6.5v4.5m2-4.5v4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            : '<i class="fa fa-'.$escape($icon).'" aria-hidden="true"></i>';
        return $html.'>'.$glyph.'</'.$tag.'>';
    }
}
