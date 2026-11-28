import {test, expect, Page} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const attributeCode = 'bagql_e2e_color';
export const categoryUrlKey = 'bagql-e2e-category';
export const expectedCounts = {'E2E Blue': 1, 'E2E Red': 2};

export const productAttributeQuery = (categoryId?: number) => {
    const categoryArgument = categoryId ? `, category_id: ${categoryId}` : '';
    return `{ productAttribute(code: "${attributeCode}"${categoryArgument}) { id code label options { label value product_count } } }`;
};

export type GraphQlResult = {
    status: number,
    body: any,
};

const token = () => process.env.TEST_TOKEN;

/**
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configureTheme(page: Page, theme: string) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({theme, config: {}}),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
}

export async function openHomepage(page: Page) {
    const response = await page.goto('/', {waitUntil: 'load'});
    expect(response, 'Homepage response').not.toBeNull();
    expect(response!.status()).toBe(200);
}

/**
 * Send a GraphQL query from within the page, so that the same origin and the CSP of the theme apply
 */
export async function queryFromPage(page: Page, query: string): Promise<GraphQlResult> {
    return page.evaluate(async (query: string) => {
        const response = await fetch('/graphql', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify({query}),
        });

        return {status: response.status, body: await response.json()};
    }, query);
}

export async function getCategoryId(page: Page): Promise<number> {
    const result = await queryFromPage(page, `{ categoryList(filters: {url_key: {eq: "${categoryUrlKey}"}}) { id } }`);
    const categoryId = Number(result.body?.data?.categoryList?.[0]?.id ?? 0);
    expect(categoryId, 'Category ID (is Yireo_ByAttributeGraphQlTestFixture enabled?)').toBeGreaterThan(0);

    return categoryId;
}

export function getCounts(result: GraphQlResult): Record<string, number> {
    expect(result.status).toBe(200);
    expect(result.body.errors, JSON.stringify(result.body)).toBeUndefined();

    const counts: Record<string, number> = {};
    for (const option of result.body.data.productAttribute.options) {
        counts[option.label] = option.product_count;
    }

    return counts;
}

export {test, expect};
