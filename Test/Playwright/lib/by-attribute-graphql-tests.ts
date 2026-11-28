import {
    test,
    expect,
    configureTheme,
    openHomepage,
    queryFromPage,
    getCategoryId,
    getCounts,
    attributeCode,
    expectedCounts,
    productAttributeQuery,
} from './by-attribute-graphql';

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineByAttributeGraphQlTests(theme: string) {
    test.beforeEach(async function ({page}) {
        await configureTheme(page, theme);
        await openHomepage(page);
    });

    test('returns the attribute with the product count of every option', async function ({page}) {
        const result = await queryFromPage(page, productAttributeQuery());

        expect(getCounts(result)).toEqual(expectedCounts);
        expect(result.body.data.productAttribute.code).toBe(attributeCode);
        expect(result.body.data.productAttribute.label).toBe('BAGQL E2E Color');
    });

    test('limits the product counts to a category', async function ({page}) {
        const categoryId = await getCategoryId(page);
        const result = await queryFromPage(page, productAttributeQuery(categoryId));

        expect(getCounts(result)).toEqual(expectedCounts);
    });

    test('returns the same result for a GET request as for a POST request', async function ({page}) {
        const query = productAttributeQuery();
        const response = await page.request.get('/graphql?query=' + encodeURIComponent(query));
        expect(response.status()).toBe(200);
        const getResult = {status: response.status(), body: await response.json()};

        expect(getCounts(getResult)).toEqual(expectedCounts);
        expect(getResult.body).toEqual((await queryFromPage(page, query)).body);
    });

    test('returns an error for an invalid attribute code', async function ({page}) {
        const result = await queryFromPage(page, '{ productAttribute(code: "Invalid-Code") { id } }');

        expect(result.status).toBe(200);
        expect(result.body.errors?.[0]?.message).toBe('Invalid product attribute code.');
    });

    test('returns an error for an unknown attribute', async function ({page}) {
        const result = await queryFromPage(page, '{ productAttribute(code: "bagql_e2e_unknown") { id } }');

        expect(result.body.errors?.[0]?.message).toBe('No such attribute could be found');
    });

    test('sends the query from the page without CSP violations', async function ({page}) {
        const violations: string[] = [];
        page.on('console', message => {
            if (message.type() === 'error' && /content security policy/i.test(message.text())) {
                violations.push(message.text());
            }
        });

        const result = await queryFromPage(page, productAttributeQuery());

        expect(getCounts(result)).toEqual(expectedCounts);
        expect(violations).toEqual([]);
    });
}
