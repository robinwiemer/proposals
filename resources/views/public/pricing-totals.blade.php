<div class="price-totals table-totals" data-pricing-totals="{{ $block['id'] }}" aria-label="Summen dieser Preistabelle" :aria-busy="pending">
    @foreach(\App\Services\Pricing::tableTotals($block, $totals) as $period => $amounts)
        <div class="table-total-period">
            <p class="table-total-label">{{ ['once'=>'Einmalig','month'=>'Monatlich','year'=>'Jährlich'][$period] }}</p>
            @foreach(['net'=>'Nettosumme','tax'=>'Steuer','gross'=>'Bruttosumme'] as $key => $label)
                <div class="table-total-row {{ $key==='gross'?'table-total-gross':'' }}">
                    <span>{{ $label }}</span>
                    <span x-text="money(tableTotals(@js($block['id']))[@js($period)]?.[@js($key)] || 0)">{{ \App\Services\Pricing::format($amounts[$key], $snapshot['currency']) }}</span>
                </div>
            @endforeach
        </div>
    @endforeach
    <p class="field-help" x-show="pending" x-cloak>Wird neu berechnet …</p>
</div>
