import {test, HYVA_THEME} from './lib/by-attribute-graphql';
import {defineByAttributeGraphQlTests} from './lib/by-attribute-graphql-tests';

test.describe('ByAttribute GraphQL (Hyva)', function () {
    defineByAttributeGraphQlTests(HYVA_THEME);
});
