#!/bin/bash
# Install the fixture module Yireo_ByAttributeGraphQlTestFixture, needed by the Playwright tests (never in production)
set -e
MODULE_DIR=$(cd "$(dirname "$(readlink -f "$0")")" && pwd)

composer config repositories.yireo-byattribute-graph-ql-test-fixture path "$MODULE_DIR/Test/Fixture/ByAttributeGraphQlTestFixture"
composer show yireo/magento2-byattribute-graph-ql-test-fixture >/dev/null 2>&1 \
  || composer require -n -- yireo/magento2-byattribute-graph-ql-test-fixture:@dev
bin/magento module:enable Yireo_ByAttributeGraphQlTestFixture
