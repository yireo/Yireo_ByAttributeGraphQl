# The Playwright tests need the fixture module Yireo_ByAttributeGraphQlTestFixture, which creates a product attribute, a category and products
case "${GITHUB_JOB:-$CI_JOB_NAME}" in playwright*)
  composer config repositories.local-source path /tmp/magento/package-source
  composer config repositories.local-source-fixture path /tmp/magento/package-source/Test/Fixture/ByAttributeGraphQlTestFixture
  composer require -n -- yireo/magento2-byattribute-graph-ql:@dev yireo/magento2-byattribute-graph-ql-test-fixture:@dev
  ;;
esac
