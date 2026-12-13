#!/usr/bin/env bash

rm -R local dist updates docker-vagrant .DS_Store .idea package.json gulpfile.js phpstan.neon
rm config/DEBUG config/config.template.json
rm composer.phar composer.lock codeception.yml phpci.yml .gitignore .travis.yml .editorconfig
rm package-lock.json composer.json pnpm-lock.yaml pnpm-workspace.yaml
rm config/TEST_DOMAIN
rm assets/phpstan-helper.php
rm pa11y.json vite.config.js CLAUDE.md
rm -Rf docs/technical
rm -Rf bin/
rm -R assets/OpenOffice-Template-ods
rm -R assets/OpenOffice-Template-odt
mv web/index-production.php web/index.php
rm -R vendor/bin

find ./web/ -name "*\.map" -exec rm {} \;
chmod -R u+rwx web/js/bower/yii2-pjax/.git
rm -R web/js/src
rm -R web/js/bootstrap-datetimepicker.js
rm -R web/js/bower
rm -R vendor/tecnickcom/tcpdf/examples
rm -R vendor/swiftmailer/swiftmailer/tests
rm -R vendor/doctrine/lexer/tests
rm -R vendor/ezyang/htmlpurifier/tests
rm -R vendor/mailjet/mailjet-apiv3-php/test
rm -R vendor/symfony/http-client-contracts/Test
rm -R vendor/symfony/service-contracts/Test
rm -R vendor/scssphp/scssphp/bin
rm -R vendor/cebe/markdown/bin
rm -R vendor/predis/predis/docker
rm -R vendor/yiisoft/yii2/i18n/migrations
rm -R vendor/yiisoft/yii2/log/migrations
rm -R vendor/bower-asset
rm -Rf vendor/s1syphos/php-simple-captcha/demo/
rm -Rf vendor/s1syphos/php-simple-captcha/tests/
rm -Rf vendor/tecnickcom/tc-lib-pdf/doc
rm -Rf vendor/tecnickcom/tcpdf/test
rm -Rf vendor/guzzlehttp/promises/docs
rm -Rf vendor/phpoffice/wmf/docs
rm -Rf vendor/phpoffice/wmf/tests
find vendor/ -name "README.md" -exec rm {} \;
find vendor/ -name "README" -exec rm {} \;
find vendor/ -name "CHANGELOG.md" -exec rm {} \;
find vendor/ -name "UPGRADING.md" -exec rm {} \;
find vendor/ -name "VERSION" -exec rm {} \;
find vendor/ -name "CLAUDE.md" -exec rm {} \;
find vendor/ -name "AGENTS.md" -exec rm {} \;
find vendor/ -name "SECURITY.md" -exec rm {} \;
find vendor/ -name "phpunit.xml.dist" -exec rm {} \;
rm ./vendor/s1syphos/php-simple-captcha/fonts/LinLibertine_Rah.ttf
rm ./vendor/s1syphos/php-simple-captcha/fonts/Hack-Regular.ttf
rm ./vendor/s1syphos/php-simple-captcha/fonts/Bitter-Bold.ttf
rm ./vendor/s1syphos/php-simple-captcha/fonts/Vollkorn-Regular.ttf
rm -R vendor/endroid/qr-code/assets/ # Replaced by bundled TTF
find vendor -type l -exec rm {} \;
rm -R vendor/cebe/markdown/tests
rm -R tests/
rm migrations/m1*
rm migrations/m20*
rm migrations/m21*
rm migrations/m22*
rm migrations/m23*
rm migrations/m24*
find . -name ".DS_Store" -exec rm {} \;
find . -name ".git" -exec rm -rf {} \;
find . -name ".github" -exec rm -rf {} \;
find . -name ".gitignore" -exec rm {} \;
find . -name ".gitattributes" -exec rm {} \;
find . -name ".php-cs-fixer.php" -exec rm {} \;
find . -name ".editorconfig" -exec rm {} \;
find . -name ".woodpecker.yml" -exec rm {} \;
find . -name ".travis" -exec rm {} \;
find . -name ".travis.yml" -exec rm {} \;
find . -name ".scrutinizer.yml" -exec rm {} \;
find . -name ".php-cs-fixer.dist.php" -exec rm {} \;
find . -name "phpunit9.xml.dist" -exec rm {} \;
find . -name ".php_cs.dist" -exec rm {} \;
find . -name ".phpstorm.meta.php" -exec rm {} \;
find . -name "phpunit.xml" -exec rm {} \;
find . -name ".eslintrc.js" -exec rm {} \;
find . -name "phpstan-baseline.neon" -exec rm {} \;
find . -name "phpstan.neon.dist" -exec rm {} \;
find . -name ".readthedocs.yaml" -exec rm {} \;
find . -name ".phpstan.neon.dist" -exec rm {} \;
find . -name ".phpcs.xml.dist" -exec rm {} \;
find . -name ".phpcs.xml" -exec rm {} \;
find . -name "CONTRIBUTING.md" -exec rm {} \;
find . -name "CHANGELOG.TXT" -exec rm {} \;
find . -name "composer.json" -exec rm {} \;
find . -name "Makefile" -exec rm {} \;
find . -name "UPGRADE.md" -exec rm {} \;
rm runtime/logs/app.log
rm ./vendor/bin/json5
rm vendor/colinodell/json5/bin/json5
rm config/config.json
rm config/config_tests.json

rm config/defines.php-e
rm phpstan.use-baseline.neon
rm eslint.config.mjs
rm .eslintrc.cjs
rm .eslintrc.js
rm .env.example
rm docker-compose.development.yml
rm docker-compose.yml
rm docs/*.sh
rm docs/*.php
