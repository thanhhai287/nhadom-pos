export function normalizeVietnamese(input) {
    if (input === null || input === undefined) {
        return '';
    }

    return String(input)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd')
        .replace(/Đ/g, 'd')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

function getProductSearchFields(product) {
    const normalizedName = normalizeVietnamese(product.product_name || '');
    const code = String(product.product_code || '').trim().toLowerCase();
    const productBarcode = String(product.product_barcode || '').trim().toLowerCase();
    const barcode = String(product.barcode || '').trim().toLowerCase();

    return {
        normalizedName,
        code,
        productBarcode,
        barcode,
    };
}

export function matchesProductQuery(product, rawQuery) {
    const query = normalizeVietnamese(rawQuery);
    if (!query) {
        return true;
    }

    const { normalizedName, code, productBarcode, barcode } = getProductSearchFields(product);
    const compactQuery = query.replace(/\s+/g, '');

    return (
        normalizedName.includes(query) ||
        (code !== '' && code.includes(compactQuery)) ||
        (productBarcode !== '' && productBarcode.includes(compactQuery)) ||
        (barcode !== '' && barcode.includes(compactQuery))
    );
}

export function searchProducts(products, rawQuery, limit = 20) {
    const query = normalizeVietnamese(rawQuery);
    if (!query || !Array.isArray(products) || products.length === 0) {
        return [];
    }

    const compactQuery = query.replace(/\s+/g, '');
    const scored = [];

    for (const product of products) {
        const { normalizedName, code, productBarcode, barcode } = getProductSearchFields(product);

        let rank = 0;
        if (
            (productBarcode !== '' && productBarcode === compactQuery) ||
            (code !== '' && code === compactQuery) ||
            (barcode !== '' && barcode === compactQuery)
        ) {
            rank = 4;
        } else if (
            (productBarcode !== '' && productBarcode.startsWith(compactQuery)) ||
            (code !== '' && code.startsWith(compactQuery)) ||
            normalizedName.startsWith(query)
        ) {
            rank = 3;
        } else if (
            (productBarcode !== '' && productBarcode.includes(compactQuery)) ||
            (code !== '' && code.includes(compactQuery)) ||
            (barcode !== '' && barcode.includes(compactQuery))
        ) {
            rank = 2;
        } else if (normalizedName.includes(query)) {
            rank = 1;
        }

        if (rank > 0) {
            scored.push({ product, rank });
        }
    }

    scored.sort((a, b) => {
        if (b.rank !== a.rank) {
            return b.rank - a.rank;
        }
        return String(a.product.product_name || '').localeCompare(String(b.product.product_name || ''), 'vi');
    });

    return scored.slice(0, Math.max(1, limit)).map((entry) => entry.product);
}

export function findProductByExactCode(products, rawCode) {
    const target = String(rawCode ?? '').trim().toLowerCase();
    if (!target || !Array.isArray(products)) {
        return null;
    }

    const byProductBarcode = products.find(
        (item) => item.product_barcode && String(item.product_barcode).trim().toLowerCase() === target
    );
    if (byProductBarcode) {
        return byProductBarcode;
    }

    const byProductCode = products.find(
        (item) => item.product_code && String(item.product_code).trim().toLowerCase() === target
    );
    if (byProductCode) {
        return byProductCode;
    }

    const byBarcodeFallback = products.find(
        (item) => item.barcode && String(item.barcode).trim().toLowerCase() === target
    );

    return byBarcodeFallback || null;
}
