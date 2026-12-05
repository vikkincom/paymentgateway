<?php

namespace App\Http;

use Illuminate\Support\Str;

final class Guides
{
    private const SECTIONS = [
        'merchant-portal' => ['V0.1','Merchant portal'],
        'crypto-checkout' => ['V0.2','Crypto checkout'],
        'merchant-operations' => ['V0.3','Merchant operations'],
        'store-integration' => ['V0.4','API and WooCommerce'],
        'administration' => ['V0.5','Platform administration'],
        'live-pilot' => ['V1.0','Live merchant pilot'],
    ];

    public function show(string $section = 'merchant-portal')
    {
        abort_unless(isset(self::SECTIONS[$section]),404);
        $locale = app()->getLocale();
        $translated = in_array($locale,['pt_BR','hi'],true) && !request()->boolean('full');
        $file = $translated ? "docs/$locale/$section.md" : "docs/$section.md";
        $source = file_get_contents(base_path($file));
        return view('app', ['screen' => 'docs', 'data' => ['sections' => self::SECTIONS, 'active' => $section,
            'html' => Str::markdown($source, ['html_input' => 'strip', 'allow_unsafe_links' => false])]]);
    }
}
