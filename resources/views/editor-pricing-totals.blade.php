<div class="price-totals table-totals" :data-pricing-totals="block.id" aria-label="Summen dieser Preistabelle">
    <template x-for="(amounts, period) in tableTotals(block)" :key="period">
        <div class="table-total-period">
            <p class="table-total-label" x-text="billingLabels[period]"></p>
            <div class="table-total-row"><span>Nettosumme</span><span x-text="money(amounts.net / 100)"></span></div>
            <div class="table-total-row"><span>Steuer</span><span x-text="money(amounts.tax / 100)"></span></div>
            <div class="table-total-row table-total-gross"><span>Bruttosumme</span><span x-text="money(amounts.gross / 100)"></span></div>
        </div>
    </template>
</div>
