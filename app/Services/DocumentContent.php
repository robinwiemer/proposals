<?php

namespace App\Services;

use App\Models\Asset;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class DocumentContent
{
    public function clean(array $content): array
    {
        $rules = [
            'design' => 'sometimes|in:standard,studio',
            'font_scale' => 'sometimes|integer|min:80|max:140',
            'cover' => 'required|array:title,subtitle,color,asset_id,web_asset_id,logo_asset_id',
            'cover.title' => 'present|string|max:250', 'cover.subtitle' => 'nullable|string|max:600',
            'cover.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'cover.asset_id' => 'nullable|uuid|exists:assets,id',
            'cover.web_asset_id' => 'nullable|uuid|exists:assets,id',
            'cover.logo_asset_id' => 'nullable|uuid|exists:assets,id',
            'sections' => 'required|array|min:1|max:30',
            'sections.*' => 'array:id,title,blocks',
            'sections.*.id' => 'required|string|regex:/^[a-zA-Z0-9_-]+$/|max:70|distinct',
            'sections.*.title' => 'required|string|max:120',
            'sections.*.blocks' => 'present|array|max:60',
            'sections.*.blocks.*' => 'array:id,type,html,title,asset_id,caption,image_height,video_url,color,text_color,layout,items,required_choice',
            'sections.*.blocks.*.id' => 'required|string|regex:/^[a-zA-Z0-9_-]+$/|max:70|distinct',
            'sections.*.blocks.*.type' => 'required|in:text,image,split,video,pricing,signature',
            'sections.*.blocks.*.html' => 'nullable|string|max:100000',
            'sections.*.blocks.*.title' => 'nullable|string|max:250',
            'sections.*.blocks.*.asset_id' => 'nullable|uuid|exists:assets,id',
            'sections.*.blocks.*.caption' => 'nullable|string|max:600',
            'sections.*.blocks.*.image_height' => 'nullable|integer|min:1|max:3000',
            'sections.*.blocks.*.video_url' => 'nullable|url:https|max:1000',
            'sections.*.blocks.*.color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sections.*.blocks.*.text_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sections.*.blocks.*.layout' => 'sometimes|in:default,band,panel,full-bleed',
            'sections.*.blocks.*.required_choice' => 'sometimes|boolean',
            'sections.*.blocks.*.items' => 'sometimes|array|max:100',
            'sections.*.blocks.*.items.*' => 'array:id,name,description,unit_price,quantity,tax_rate,billing,kind,selected,editable_quantity,discount_type,discount_value',
            'sections.*.blocks.*.items.*.id' => 'required|string|regex:/^[a-zA-Z0-9_-]+$/|max:70|distinct',
            'sections.*.blocks.*.items.*.name' => 'required|string|max:250',
            'sections.*.blocks.*.items.*.description' => 'nullable|string|max:3000',
            'sections.*.blocks.*.items.*.unit_price' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
            'sections.*.blocks.*.items.*.quantity' => 'required|numeric|min:0.001|max:100000|decimal:0,3',
            'sections.*.blocks.*.items.*.tax_rate' => 'required|numeric|min:0|max:100|decimal:0,2',
            'sections.*.blocks.*.items.*.billing' => 'required|in:once,month,year',
            'sections.*.blocks.*.items.*.kind' => 'required|in:fixed,optional,choice,discount',
            'sections.*.blocks.*.items.*.selected' => 'sometimes|boolean',
            'sections.*.blocks.*.items.*.editable_quantity' => 'sometimes|boolean',
            'sections.*.blocks.*.items.*.discount_type' => 'required|in:percent,fixed',
            'sections.*.blocks.*.items.*.discount_value' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
        ];
        Validator::make($content, $rules)->validate();
        $content = $this->withSharedCover($content);
        if (isset($content['font_scale'])) $content['font_scale'] = (int) $content['font_scale'];
        $sanitizer = new HtmlSanitizer((new HtmlSanitizerConfig())->allowSafeElements()
            ->dropElement('img')->dropElement('video')->dropElement('audio')
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer'));
        foreach ($content['sections'] as &$section) {
            foreach ($section['blocks'] as &$block) {
                $block['html'] = $sanitizer->sanitize($block['html'] ?? '');
                if (isset($block['image_height'])) $block['image_height'] = (int) $block['image_height'];
                if (!empty($block['video_url']) && !$this->videoEmbed($block['video_url'])) {
                    throw ValidationException::withMessages(['content' => 'Videos bitte als gültigen YouTube- oder Vimeo-Link einfügen.']);
                }
                foreach ($block['items'] ?? [] as $index => $item) {
                    if ($item['discount_type'] === 'percent' && (float) $item['discount_value'] > 100) {
                        throw ValidationException::withMessages(['content' => 'Ein prozentualer Rabatt darf höchstens 100 % betragen.']);
                    }
                    if ($item['kind'] === 'discount') {
                        $block['items'][$index] = array_replace($item, [
                            'unit_price' => '0', 'quantity' => '1', 'tax_rate' => '0', 'billing' => 'once',
                            'selected' => false, 'editable_quantity' => false,
                        ]);
                    }
                }
            }
        }
        return $content;
    }

    public static function fontScale(array $content): float
    {
        return max(80, min(140, (int) ($content['font_scale'] ?? 100))) / 100;
    }

    public function videoEmbed(?string $url): ?string
    {
        if (!$url) return null;
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'])) {
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            $id = $host === 'youtu.be' ? trim($path, '/') : ($query['v'] ?? basename($path));
            return preg_match('/^[a-zA-Z0-9_-]{11}$/', (string) $id) ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
        }
        if (in_array($host, ['vimeo.com', 'www.vimeo.com']) && preg_match('~^/(\d+)$~', $path, $match)) {
            return 'https://player.vimeo.com/video/'.$match[1];
        }
        return null;
    }

    public function merge(array $content, array $variables): array
    {
        $walk = function ($value, $key = '') use (&$walk, $variables) {
            if (is_array($value)) {
                foreach ($value as $k => $v) $value[$k] = $walk($v, (string) $k);
                return $value;
            }
            if (!is_string($value)) return $value;
            return strtr($value, array_map(fn ($v) => $key === 'html' ? e($v) : $v, $variables));
        };
        return $this->clean($walk($content));
    }

    public function assertPublishable(array $content): void
    {
        $blocks = collect($content['sections'])->flatMap(fn ($section) => $section['blocks']);
        if ($blocks->where('type', 'signature')->count() !== 1) {
            throw ValidationException::withMessages(['content' => 'Bitte genau einen Unterschriftsblock einfügen.']);
        }
        if (preg_match('/\{\{[^}]+\}\}/', json_encode($content))) {
            throw ValidationException::withMessages(['content' => 'Das Angebot enthält noch nicht ausgefüllte Platzhalter.']);
        }
        foreach ($blocks as $block) {
            if (in_array($block['type'], ['image', 'split']) && empty($block['asset_id'])) {
                throw ValidationException::withMessages(['content' => 'Bitte für jeden Bildblock ein Bild auswählen.']);
            }
            if ($block['type'] === 'video' && empty($block['video_url'])) {
                throw ValidationException::withMessages(['content' => 'Bitte einen Link für den Videoblock eintragen.']);
            }
        }
    }

    public function assetIds(array $snapshot): array
    {
        $ids = [$snapshot['brand']['logo'] ?? null, $snapshot['content']['cover']['asset_id'] ?? null, $snapshot['content']['cover']['web_asset_id'] ?? null, $snapshot['content']['cover']['logo_asset_id'] ?? null];
        foreach ($snapshot['content']['sections'] ?? [] as $section) {
            foreach ($section['blocks'] as $block) $ids[] = $block['asset_id'] ?? null;
        }
        return array_values(array_unique(array_filter($ids)));
    }

    public function withSharedCover(array $content): array
    {
        $content['cover']['asset_id'] = $this->coverAssetId($content);
        unset($content['cover']['web_asset_id']);
        return $content;
    }

    public function coverAssetId(array $content): ?string
    {
        $cover = $content['cover'];
        // Read the short-lived separate-image format, but only save one source.
        if (array_key_exists('web_asset_id', $cover)) return $cover['web_asset_id'];

        $assetId = $cover['asset_id'] ?? null;
        if (!$assetId || ($content['design'] ?? 'standard') !== 'studio') return $assetId;

        if (!$this->isLegacyStudioCover($assetId)) return $assetId;

        // Legacy snapshots already contain this photo in their body. Never add
        // access to an asset outside the published document or rewrite it.
        $photoPath = 'assets/studio/'.hash_file('sha256', resource_path('templates/studio/images/console.jpeg')).'.jpeg';
        return Asset::whereIn('id', $this->assetIds(['content' => $content]))
            ->where('path', $photoPath)->value('id') ?? $assetId;
    }

    public function isLegacyStudioCover(?string $assetId): bool
    {
        if (!$assetId) return false;
        $path = 'assets/studio/'.hash_file('sha256', resource_path('templates/studio/images/cover.jpeg')).'.jpeg';
        return Asset::whereKey($assetId)->value('path') === $path;
    }

    public static function coverTextColor(string $color): string
    {
        [$red, $green, $blue] = sscanf($color, '#%2x%2x%2x');
        return ($red * 299 + $green * 587 + $blue * 114) / 1000 >= 150 ? '#222222' : '#ffffff';
    }

    public static function withoutPricing(array $content): array
    {
        $sections = [];
        foreach ($content['sections'] as $section) {
            $blocks = array_values(array_filter($section['blocks'], fn ($block) => $block['type'] !== 'pricing'));
            if ($blocks !== [] || $section['blocks'] === []) {
                $sections[] = [...$section, 'blocks' => $blocks];
            }
        }
        $content['sections'] = $sections ?: [[...$content['sections'][0], 'blocks' => []]];

        return $content;
    }

    public static function blank(string $title = '{{angebot}}', bool $contract = false): array
    {
        $intro = $contract ? 'bitte lesen Sie den Vertrag und die vereinbarten Bedingungen.' : 'vielen Dank für Ihr Vertrauen. Wir freuen uns, Ihnen unseren Vorschlag vorstellen zu dürfen.';
        $signature = $contract ? 'Bitte bestätigen Sie den Vertrag mit Ihrer Unterschrift.' : 'Prüfen Sie die Leistungen und bestätigen Sie das Angebot mit Ihrer Unterschrift.';
        $content = ['cover' => ['title' => $title, 'subtitle' => $contract ? 'Ein Vertrag mit {{kunde}}' : 'Ein Vorschlag für {{kunde}}', 'color' => '#183f3b', 'asset_id' => null], 'sections' => [
            ['id' => (string) Str::uuid(), 'title' => 'Einleitung', 'blocks' => [['id' => (string) Str::uuid(), 'type' => 'text', 'html' => '<h2>Gemeinsam etwas bewegen.</h2><p>Hallo {{kontakt}},</p><p>'.$intro.'</p>']]],
            ['id' => (string) Str::uuid(), 'title' => 'Ihre Investition', 'blocks' => [['id' => (string) Str::uuid(), 'type' => 'pricing', 'title' => 'Leistungsübersicht', 'required_choice' => false, 'items' => []]]],
            ['id' => (string) Str::uuid(), 'title' => 'Nächste Schritte', 'blocks' => [['id' => (string) Str::uuid(), 'type' => 'signature', 'title' => 'Lassen Sie uns starten.', 'html' => '<p>'.$signature.'</p>']]],
        ]];

        return $contract ? self::withoutPricing($content) : $content;
    }
}
