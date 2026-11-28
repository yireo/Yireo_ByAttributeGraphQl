import {test, LUMA_THEME} from './lib/by-attribute-graphql';
import {defineByAttributeGraphQlTests} from './lib/by-attribute-graphql-tests';

test.describe('ByAttribute GraphQL (Luma)', function () {
    defineByAttributeGraphQlTests(LUMA_THEME);
});
