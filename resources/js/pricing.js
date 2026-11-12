export const billingLabels = { once: 'Einmalig', month: 'Monatlich', year: 'Jährlich' };

export function totalsByPeriod(lines) {
    const periods = {};
    for (const line of lines) {
        for (const [period, amounts] of Object.entries(line.periods ?? { [line.billing]: line })) {
            periods[period] ??= { net: 0, tax: 0, gross: 0 };
            if (line.included) for (const key of ['net', 'tax', 'gross']) periods[period][key] += amounts[key];
        }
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

export function tableLines(block) {
    const lines = block.items.filter(item => item.kind !== 'discount').map(item => ({
        ...lineAmounts(item), id: item.id, billing: item.billing, tax_rate: item.tax_rate,
        included: item.kind === 'fixed' || !!item.selected,
    }));
    const remaining = lines.filter(line => line.included).map(line => ({ ...line }));
    const subtotal = remaining.reduce((sum, line) => sum + BigInt(line.net), 0n);
    for (const item of block.items.filter(item => item.kind === 'discount')) {
        const available = remaining.reduce((sum, line) => sum + BigInt(line.net), 0n);
        const value = scaled(item.discount_value, 2);
        const requested = item.discount_type === 'fixed' ? value : (subtotal * value + 5000n) / 10000n;
        const amount = requested > available ? available : requested;
        const line = { id: item.id, included: true, billing: 'once', net: amount === 0n ? 0 : -Number(amount), tax: 0, gross: 0, periods: {} };
        let cumulative = 0n, allocated = 0n;
        for (const source of remaining) {
            cumulative += BigInt(source.net);
            const target = available > 0n ? (amount * cumulative + available / 2n) / available : 0n;
            const share = Number(target - allocated);
            allocated = target;
            source.net -= share;
            const newTax = Number((BigInt(source.net) * scaled(source.tax_rate, 2) + 5000n) / 10000n);
            const taxReduction = source.tax - newTax;
            source.tax = newTax;
            line.periods[source.billing] ??= { net: 0, tax: 0, gross: 0 };
            line.periods[source.billing].net -= share;
            line.periods[source.billing].tax -= taxReduction;
            line.periods[source.billing].gross -= share + taxReduction;
            line.tax -= taxReduction;
        }
        line.gross = line.net + line.tax;
        lines.push(line);
    }
    return lines;
}
