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
    const unitBarcodes = Array.isArray(product.units)
        ? product.units
            .map((u) => (u && u.barcode ? String(u.barcode).trim().toLowerCase() : ''))
            .filter(Boolean)
        : [];

    const variantCodes = [];
    const variantLabels = [];
    if (Array.isArray(product.variants)) {
        for (const v of product.variants) {
            if (!v) {
                continue;
            }
            if (v.sku) {
                variantCodes.push(String(v.sku).trim().toLowerCase());
            }
            if (v.barcode) {
                variantCodes.push(String(v.barcode).trim().toLowerCase());
            }
            if (v.variant_label) {
                variantLabels.push(normalizeVietnamese(v.variant_label));
            }
        }
    }

    return {
        normalizedName,
        code,
        productBarcode,
        barcode,
        unitBarcodes,
        variantCodes,
        variantLabels,
    };
}

export function matchesProductQuery(product, rawQuery) {
    const query = normalizeVietnamese(rawQuery);
    if (!query) {
        return true;
    }

    const {
        normalizedName,
        code,
        productBarcode,
        barcode,
        unitBarcodes,
        variantCodes,
        variantLabels,
    } = getProductSearchFields(product);
    const compactQuery = query.replace(/\s+/g, '');

    return (
        normalizedName.includes(query) ||
        (code !== '' && code.includes(compactQuery)) ||
        (productBarcode !== '' && productBarcode.includes(compactQuery)) ||
        (barcode !== '' && barcode.includes(compactQuery)) ||
        unitBarcodes.some((ub) => ub.includes(compactQuery)) ||
        variantCodes.some((vc) => vc.includes(compactQuery)) ||
        variantLabels.some((vl) => `${normalizedName} ${vl}`.includes(query) || vl.includes(query))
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
        const {
            normalizedName,
            code,
            productBarcode,
            barcode,
            unitBarcodes,
            variantCodes,
            variantLabels,
        } = getProductSearchFields(product);

        let rank = 0;
        if (
            (productBarcode !== '' && productBarcode === compactQuery) ||
            (code !== '' && code === compactQuery) ||
            (barcode !== '' && barcode === compactQuery) ||
            unitBarcodes.some((ub) => ub === compactQuery) ||
            variantCodes.some((vc) => vc === compactQuery)
        ) {
            rank = 4;
        } else if (
            (productBarcode !== '' && productBarcode.startsWith(compactQuery)) ||
            (code !== '' && code.startsWith(compactQuery)) ||
            unitBarcodes.some((ub) => ub.startsWith(compactQuery)) ||
            variantCodes.some((vc) => vc.startsWith(compactQuery)) ||
            normalizedName.startsWith(query)
        ) {
            rank = 3;
        } else if (
            (productBarcode !== '' && productBarcode.includes(compactQuery)) ||
            (code !== '' && code.includes(compactQuery)) ||
            (barcode !== '' && barcode.includes(compactQuery)) ||
            unitBarcodes.some((ub) => ub.includes(compactQuery)) ||
            variantCodes.some((vc) => vc.includes(compactQuery))
        ) {
            rank = 2;
        } else if (
            normalizedName.includes(query) ||
            variantLabels.some((vl) => `${normalizedName} ${vl}`.includes(query) || vl.includes(query))
        ) {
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

/**
 * Resolve exact code/barcode against variant barcode/SKU first, then conversion unit barcode, then product barcode/code.
 * Returns { product, unit, variant } when matched, or null.
 */
export function findCatalogMatchByExactCode(products, rawCode) {
    const target = String(rawCode ?? '').trim().toLowerCase();
    if (!target || !Array.isArray(products)) {
        return null;
    }

    for (const product of products) {
        if (Array.isArray(product.variants)) {
            const byVarBarcode = product.variants.find(
                (v) => v && v.barcode && String(v.barcode).trim().toLowerCase() === target
            );
            if (byVarBarcode) {
                return { product, unit: null, variant: byVarBarcode };
            }

            const byVarSku = product.variants.find(
                (v) => v && v.sku && String(v.sku).trim().toLowerCase() === target
            );
            if (byVarSku) {
                return { product, unit: null, variant: byVarSku };
            }
        }
    }

    for (const product of products) {
        if (Array.isArray(product.units)) {
            const matchedUnit = product.units.find(
                (u) => u && u.barcode && String(u.barcode).trim().toLowerCase() === target
            );
            if (matchedUnit) {
                return { product, unit: matchedUnit, variant: null };
            }
        }
    }

    const byProductBarcode = products.find(
        (item) => item.product_barcode && String(item.product_barcode).trim().toLowerCase() === target
    );
    if (byProductBarcode) {
        return { product: byProductBarcode, unit: null, variant: null };
    }

    const byProductCode = products.find(
        (item) => item.product_code && String(item.product_code).trim().toLowerCase() === target
    );
    if (byProductCode) {
        return { product: byProductCode, unit: null, variant: null };
    }

    const byBarcodeFallback = products.find(
        (item) => item.barcode && String(item.barcode).trim().toLowerCase() === target
    );
    if (byBarcodeFallback) {
        return { product: byBarcodeFallback, unit: null, variant: null };
    }

    return null;
}

export function findProductByExactCode(products, rawCode) {
    const match = findCatalogMatchByExactCode(products, rawCode);
    return match ? match.product : null;
}
