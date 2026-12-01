#!/usr/bin/env bash
# CI helper: ensure TimeTrack ^2.5 from Packagist (3.9.0: void and correction events) + full update (Symfony 7.4 via composer.json constraints).
set -euo pipefail

jq '
  ."require-dev"["nowo-tech/time-track-bundle"] = "^2.5" |
  del(.require["nowo-tech/time-track-bundle"]) |
  .require["symfony/clock"] = "^7.4" |
  .require["symfony/config"] = "^7.4" |
  .require["symfony/dependency-injection"] = "^7.4" |
  .require["symfony/form"] = "^7.4" |
  .require["symfony/mime"] = "^7.4" |
  ."require-dev"["symfony/browser-kit"] = "^7.4" |
  ."require-dev"["symfony/css-selector"] = "^7.4" |
  ."require-dev"["symfony/dom-crawler"] = "^7.4" |
  .require["symfony/framework-bundle"] = "^7.4" |
  .require["symfony/http-kernel"] = "^7.4" |
  .require["symfony/routing"] = "^7.4" |
  .require["symfony/security-bundle"] = "^7.4" |
  .require["symfony/translation"] = "^7.4" |
  .require["symfony/twig-bundle"] = "^7.4" |
  .require["symfony/validator"] = "^7.4" |
  .require["symfony/yaml"] = "^7.4" |
  .require["doctrine/doctrine-bundle"] = "^2.10"
' composer.json > composer.json.tmp
mv composer.json.tmp composer.json

bash "$(dirname "$0")/search-kit.sh"

composer update --with-all-dependencies --no-interaction --prefer-dist --no-progress
