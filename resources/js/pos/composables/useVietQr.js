export function toAsciiText(input) {
    if (!input) {
        return '';
    }

    return String(input)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd')
        .replace(/Đ/g, 'D');
}

export function normalizeVietQrAccountName(name) {
    const ascii = toAsciiText(name).toUpperCase();
    return ascii
        .replace(/[^A-Z0-9 ]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export function sanitizeVietQrAddInfo(addInfo) {
    const ascii = toAsciiText(addInfo);
    const cleaned = ascii
        .replace(/[^A-Za-z0-9 ]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    return cleaned.slice(0, 25).trim();
}

export function makePaymentRefFromUuid(clientUuid) {
    if (!clientUuid) {
        return '';
    }

    const alnum = String(clientUuid)
        .replace(/[^A-Za-z0-9]/g, '')
        .toUpperCase();

    if (!alnum) {
        return '';
    }

    return `ND${alnum.slice(0, 8)}`;
}

export function hasVietQrAccount(config) {
    if (!config || typeof config !== 'object') {
        return false;
    }

    const bin = String(config.bank_bin || config.bin || '').trim();
    const accountNo = String(config.bank_account_no || config.account_no || '').replace(/[^A-Za-z0-9]/g, '');

    return bin !== '' && accountNo !== '';
}

export function buildVietQrImageUrl(amountVnd, addInfo, config) {
    if (!config || config.enabled === false || !hasVietQrAccount(config)) {
        return null;
    }

    const bin = String(config.bank_bin || config.bin || '').trim();
    const accountNo = String(config.bank_account_no || config.account_no || '').replace(/[^A-Za-z0-9]/g, '');
    const template = String(config.template || config.vietqr_template || 'compact2').trim() || 'compact2';
    const accountName = normalizeVietQrAccountName(config.bank_account_name || config.account_name || '');
    const safeAmount = Math.max(0, Math.round(Number(amountVnd) || 0));
    const safeAddInfo = sanitizeVietQrAddInfo(addInfo);

    const params = new URLSearchParams();
    params.set('amount', String(safeAmount));
    params.set('addInfo', safeAddInfo);
    if (accountName) {
        params.set('accountName', accountName);
    }

    // URLSearchParams encodes spaces as '+'; normalize to %20 to match RFC 3986
    const queryString = params.toString().replace(/\+/g, '%20');

    return `https://img.vietqr.io/image/${encodeURIComponent(bin)}-${encodeURIComponent(accountNo)}-${encodeURIComponent(template)}.png?${queryString}`;
}
