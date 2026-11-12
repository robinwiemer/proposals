<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Pricing
{
    public function calculate(array $content, array $selection = [], bool $requireChoices = false): array
    {
        Validator::make($selection, [
            'selected' => 'sometimes|array|max:3000', 'selected.*' => 'string|distinct|max:70',
            'quantities' => 'sometimes|array|max:3000', 'quantities.*' => 'numeric|min:0.001|max:100000|decimal:0,3',
        ])->validate();
        $selected = $selection['selected'] ?? null;
        $quantities = $selection['quantities'] ?? [];
        $known = []; $chosen = []; $normalizedQuantities = []; $lines = [];
        $totals = array_fill_keys(['once', 'month', 'year'], ['net' => 0, 'tax' => 0, 'gross' => 0]);
        foreach ($content['sections'] as $section) {
            foreach ($section['blocks'] as $block) {
                if ($block['type'] !== 'pricing') continue;
                $choiceCount = 0;
                $remaining = []; $discounts = [];
                foreach ($block['items'] ?? [] as $item) {
                    $id = $item['id']; $known[] = $id;
                    if ($item['kind'] === 'discount') {
                        if (isset($quantities[$id]) && BigDecimal::of((string) $quantities[$id])->compareTo('1') !== 0) {
                            throw ValidationException::withMessages(['selection' => 'Diese Menge kann nicht geändert werden.']);
                        }
                        $discounts[] = $item;
                        $chosen[] = $id;
                        $normalizedQuantities[$id] = '1';
                        continue;
                    }
                    $include = $item['kind'] === 'fixed' || ($selected === null ? ($item['selected'] ?? false) : in_array($id, $selected, true));
                    if ($item['kind'] === 'choice' && $include) $choiceCount++;
                    if (array_key_exists($id, $quantities) && !($item['editable_quantity'] ?? false) && BigDecimal::of((string) $quantities[$id])->compareTo((string) $item['quantity']) !== 0) {
                        throw ValidationException::withMessages(['selection' => 'Diese Menge kann nicht geändert werden.']);
                    }
                    $quantity = (string) (($item['editable_quantity'] ?? false) ? ($quantities[$id] ?? $item['quantity']) : $item['quantity']);
                    if ($include) $chosen[] = $id;
                    $normalizedQuantities[$id] = $quantity;
                    $base = BigDecimal::of((string) $item['unit_price'])->multipliedBy($quantity);
                    $discount = BigDecimal::of((string) ($item['discount_value'] ?? '0'));
                    $net = ($item['discount_type'] ?? 'percent') === 'percent'
                        ? $base->multipliedBy(BigDecimal::of(100)->minus($discount))->dividedBy(100, 2, RoundingMode::HALF_UP)
                        : $base->minus($discount)->toScale(2, RoundingMode::HALF_UP);
                    if ($net->isNegative()) $net = BigDecimal::of('0.00');
                    $tax = $net->multipliedBy((string) $item['tax_rate'])->dividedBy(100, 2, RoundingMode::HALF_UP);
                    $netCents = $net->multipliedBy(100)->toInt();
                    $taxCents = $tax->multipliedBy(100)->toInt();
                    $line = ['id' => $id, 'block_id' => $block['id'], 'name' => $item['name'], 'quantity' => $quantity, 'included' => $include, 'billing' => $item['billing'], 'net' => $netCents, 'tax' => $taxCents, 'gross' => $netCents + $taxCents];
                    $lines[$id] = $line;
                    if ($include) $remaining[$id] = $line + ['tax_rate' => $item['tax_rate']];
                    if ($include) foreach (['net', 'tax', 'gross'] as $key) $totals[$item['billing']][$key] += $line[$key];
                }
                $subtotal = array_sum(array_column($remaining, 'net'));
                foreach ($discounts as $item) {
                    $available = array_sum(array_column($remaining, 'net'));
                    $value = BigDecimal::of((string) $item['discount_value']);
                    $requested = $item['discount_type'] === 'fixed'
                        ? $value->multipliedBy(100)->toScale(0, RoundingMode::HALF_UP)->toInt()
                        : $value->multipliedBy($subtotal)->dividedBy(100, 0, RoundingMode::HALF_UP)->toInt();
                    $amount = min($available, max(0, $requested));
                    $line = ['id' => $item['id'], 'block_id' => $block['id'], 'name' => $item['name'], 'quantity' => '1',
                        'included' => true, 'billing' => 'once', 'net' => -$amount, 'tax' => 0, 'gross' => 0, 'periods' => []];
                    $cumulative = 0; $allocated = 0;
                    foreach ($remaining as &$source) {
                        // Cumulative rounding distributes every cent exactly once, across rates and periods.
                        $cumulative += $source['net'];
                        $target = $available > 0 ? BigDecimal::of($amount)->multipliedBy($cumulative)
                            ->dividedBy($available, 0, RoundingMode::HALF_UP)->toInt() : 0;
                        $share = $target - $allocated;
                        $allocated = $target;
                        $source['net'] -= $share;
                        $newTax = BigDecimal::of($source['net'])->multipliedBy((string) $source['tax_rate'])
                            ->dividedBy(100, 0, RoundingMode::HALF_UP)->toInt();
                        $taxReduction = $source['tax'] - $newTax;
                        $source['tax'] = $newTax;
                        $period = $source['billing'];
                        $line['periods'][$period] ??= ['net' => 0, 'tax' => 0, 'gross' => 0];
                        foreach (['net' => -$share, 'tax' => -$taxReduction, 'gross' => -$share - $taxReduction] as $key => $adjustment) {
                            $line['periods'][$period][$key] += $adjustment;
                            $totals[$period][$key] += $adjustment;
                        }
                        $line['tax'] -= $taxReduction;
                    }
                    unset($source);
                    $line['gross'] = $line['net'] + $line['tax'];
                    $lines[$item['id']] = $line;
                }
                if ($choiceCount > 1 || ($requireChoices && ($block['required_choice'] ?? false) && $choiceCount !== 1)) {
                    throw ValidationException::withMessages(['selection' => 'Bitte wählen Sie genau ein Paket in „'.($block['title'] ?? 'Leistungsübersicht').'“.']);
                }
            }
        }
        if (array_diff($selected ?? [], $known) || array_diff(array_keys($quantities), $known)) {
            throw ValidationException::withMessages(['selection' => 'Die Auswahl gehört nicht zu diesem Dokumentstand. Bitte laden Sie das Angebot neu.']);
        }
        return ['periods' => $totals, 'lines' => $lines, 'selection' => ['selected' => $chosen, 'quantities' => $normalizedQuantities]];
    }

    public static function tableTotals(array $block, array $calculated): array
    {
        $periods = [];
        foreach ($block['items'] as $item) {
            $line = $calculated['lines'][$item['id']];
            foreach ($line['periods'] ?? [$line['billing'] => $line] as $period => $amounts) {
                $periods[$period] ??= ['net' => 0, 'tax' => 0, 'gross' => 0];
                if ($line['included']) {
                    foreach (['net', 'tax', 'gross'] as $key) $periods[$period][$key] += $amounts[$key];
                }
            }
        }
        if (!$periods) $periods['once'] = ['net' => 0, 'tax' => 0, 'gross' => 0];
        return array_replace(array_intersect_key(array_flip(['once', 'month', 'year']), $periods), $periods);
    }

    public static function format(int $cents, string $currency = 'EUR'): string
    {
        return number_format($cents / 100, 2, ',', '.').' '.(['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF'][$currency] ?? $currency);
    }
}
