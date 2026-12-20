export const DEFAULT_CURRENCY = 'AUD';

const toNumber = (amount: string): number => {
    const parsed = Number.parseFloat(amount);

    return Number.isFinite(parsed) ? parsed : 0;
};

const normalizeCurrencyCode = (currency: string | null | undefined, fallback = DEFAULT_CURRENCY): string => {
    const normalized = currency?.trim().toUpperCase();

    return normalized || fallback;
};

export const formatMoney = (amount: string, currency: string | null | undefined): string => {
    const numericAmount = toNumber(amount);
    const currencyCode = normalizeCurrencyCode(currency);

    if (currencyCode === 'LKR') {
        return `Rs. ${numericAmount.toLocaleString('en-LK', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })}`;
    }

    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: currencyCode,
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(numericAmount);
};

export const formatConvertedMoney = (
    amount: string,
    sourceCurrency: string | null | undefined,
    displayCurrency: string | null | undefined,
    rates: Record<string, string>,
): string => {
    const sourceCurrencyCode = normalizeCurrencyCode(sourceCurrency);
    const displayCurrencyCode = normalizeCurrencyCode(displayCurrency, sourceCurrencyCode);

    if (sourceCurrencyCode === displayCurrencyCode) {
        return formatMoney(amount, displayCurrencyCode);
    }

    const rate = rates[displayCurrencyCode];

    if (rate === undefined) {
        return formatMoney(amount, sourceCurrencyCode);
    }

    const convertedAmount = Number.parseFloat(amount) * Number.parseFloat(rate);

    return formatMoney(convertedAmount.toFixed(2), displayCurrencyCode);
};
