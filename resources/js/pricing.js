export const billingLabels = { once: 'Einmalig', month: 'Monatlich', year: 'Jährlich' };

export function totalsByPeriod(lines) {
    const periods = {};
    for (const line of lines) {
        periods[line.billing] ??= { net: 0, tax: 0, gross: 0 };
        if (line.included) for (const key of ['net', 'tax', 'gross']) periods[line.billing][key] += line[key];
    }
    if (!Object.keys(periods).length) periods.once = { net: 0, tax: 0, gross: 0 };
    return Object.fromEntries(Object.keys(billingLabels).filter(key => periods[key]).map(key => [key, periods[key]]));
}

// Mirror the server's line rounding using scaled integers, including fractional quantities.
function scaled(value, places) {
    const number = Math.round(Number(value || 0) * 10 ** places);
    return Number.isSafeInteger(number) && number >= 0 ? BigInt(number) : 0n;
}

export function lineAmounts(item) {
    const base = scaled(item.unit_price, 2) * scaled(item.quantity, 3);
    const discount = scaled(item.discount_value, 2);
    const numerator = item.discount_type === 'fixed' ? base - discount * 1000n : base * (10000n - discount);
    const denominator = item.discount_type === 'fixed' ? 1000n : 10000000n;
    const net = numerator > 0n ? (numerator + denominator / 2n) / denominator : 0n;
    const tax = (net * scaled(item.tax_rate, 2) + 5000n) / 10000n;
    return { net: Number(net), tax: Number(tax), gross: Number(net + tax) };
}
