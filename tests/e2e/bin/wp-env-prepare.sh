#!/usr/bin/env bash
# Prepares a wp-env site for the fake-API E2E specs (CI and local `npx wp-env start`).
# The fake API must already listen on the host (node tests/e2e/fake-api/server.js).
set -euo pipefail
cd "$(dirname "$0")/../../.."

wp() { npx wp-env run tests-cli wp "$@"; }

wp rewrite structure '/%postname%/' --hard
wp language core install de_DE
wp plugin activate videooptimizer
wp option update videooptimizer_e2e_api "${E2E_FAKE_FROM_WP:-http://host.docker.internal:${E2E_FAKE_PORT:-4710}}"
wp videooptimizer token set e2e-fake-token
wp videooptimizer index --quiet || true
