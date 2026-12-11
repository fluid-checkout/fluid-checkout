# Development setup


## Setup coding standards and Cursor rules

Shared coding conventions, Cursor rules, and Agent skills live in the **[fluid-checkout-standards](https://github.com/fluid-checkout/fluid-checkout-standards)** repository. This repository uses a **local symlink** directing to the canonical standards so that changes to the original standards are picked up immediately by Cursor and AI tooling.

Once configured, Cursor will use the Fluid Checkout Standards rules when:

- Creating new code in Agent mode.
- Creating new code using inline prompts with `Ctrl-K`.

These rules are not used by Cursor when:

- Using code autocomplete suggestions, however, that already uses the context of the file being edited which is usually sufficient to produce code in the project's standards.


### Prerequisites

Clone the standards repo as a sibling of this repository under `wp-content/plugins/`:

```
wp-content/plugins/
├── this-repo/                   ← this repo
├── fluid-checkout-standards/    ← clone here
└── …
```

From inside this repository on the terminal, run:

```bash
git clone git@github.com:fluid-checkout/fluid-checkout-standards.git ../fluid-checkout-standards
```



### Link standards into this repository

From the root directory this repository, run:

```bash
ln -sfn ../fluid-checkout-standards fluid-checkout-standards
```

Then verify with:

```bash
test -f fluid-checkout-standards/.cursor/rules/fc-core.mdc && echo OK
```

The path `fluid-checkout-standards/` should be listed in `.gitignore` for each project repository and **must not** be committed.
The thin Cursor rule `.cursor/rules/fluid-checkout-standards.mdc` in each project points at the original standards repo `fluid-checkout-standards/.cursor/rules/`.



## Third-party file replacements manifest

[`replacements.json`](replacements.json) tracks files in this plugin that replace or fork third-party code (WooCommerce scripts, plugin compat JS, and template overrides).

Entries are grouped by `category`:

| Category | Description |
|---|---|
| `plugin-compat-js` | Compat JS forks for third-party plugins |
| `theme-compat-js` | Compat JS forks for themes |
| `plugin-compat-template` | Template overrides for third-party plugins |
| `theme-compat-template` | Template overrides for themes |
| `woocommerce-template` | WooCommerce template overrides |

Each entry maps our fork to the original source:

| Field | Description |
|---|---|
| `our_path` | Path to our fork in this plugin |
| `their_path` | Upstream source: wp-content-relative path (e.g. `plugins/woocommerce/templates/checkout/payment-method.php`) or public URL to the exact file |

### When to update

After syncing a forked file from upstream, update `@fc-version` / `@version` template headers when applicable.

When adding a new compat fork, regenerate the manifest and review the diff:

```bash
node fluid-checkout-standards/scripts/generate-replacements-json.js
```

Configuration lives in [`replacements.config.json`](replacements.config.json) (scan dirs, exclusions, and manual `their_path` / script handle overrides). See the [replacements update skill](../fluid-checkout-standards/.cursor/skills/fluid-checkout-replacements-update/SKILL.md) for the full workflow.

### Not tracked

- Files directly in `js-src/` (WooCommerce core JS forks are listed via `woocommerce_js_entries` in `replacements.config.json`)
- Built npm libraries under `js/lib/` (collapsible-block, flyout-block, sticky-states, etc.)
- PHP files directly in `inc/` (e.g. copied snippets in `checkout-fields.php`)
- PHP compat files under `inc/compat/plugins/` (copied snippets in compat classes)
- WooCommerce template overrides with `@package fluid-checkout` (Fluid Checkout originals, not third-party forks)
- FC-original compat JS with no upstream file in the source plugin or theme
- WooCommerce Checkout block replacement (`blocks/woocommerce/checkout/`)
- SCSS style forks under `sass/compat/plugins/`



## End-to-end tests

Playwright checks that a shopper can add a product, check out, and reach the order received page. The files live under `e2e/` and are not part of the plugin zip.

The site uses the Northveld seed, the Purple theme, and WooCommerce from `plugins-cache`. This suite does not install Fluid Checkout PRO.

From this repository:

```bash
cd e2e/docker
./scripts/init-env.sh
./scripts/build-plugins.sh
./scripts/up.sh
./scripts/run-tests.sh
```

`build-plugins.sh` links this checkout when `plugins-src/fluid-checkout` is missing, then builds Lite. Run it before `scripts/up.sh`. By default `plugins-src` and `plugins-cache` live under `wp-content/e2e-fc/` (outside this repository). Override with `PLUGINS_SRC`, `PLUGINS_CACHE_DIR`, or `E2E_WORKSPACE`. `up.sh` links WooCommerce into `plugins-cache` (default `WC_VERSION=stable` in `e2e/docker/.env`; explicit `9.8.0` or prerelease tags supported), starts WordPress, activates Lite, and seeds the store. When Docker cannot see this filesystem, `up.sh` copies the built tree into the site volumes. After a later rebuild, run `scripts/sync-plugins.sh --no-cache`. Set `E2E_BIND_MOUNTS=1` on a host where bind mounts work. That skips the copy.

GitHub Actions Playwright workflow is **disabled** for now. A backup lives at `e2e/github-workflow-e2e.yml.backup` (restore to `.github/workflows/e2e.yml` to re-enable). Local runs use `npm run test:e2e` and the Docker steps above. Smoke project: `flow-place-order.spec.js` (see `e2e/playwright.projects.js`).

**Playwright from the plugin root:** `npm run test:e2e` (pass flags after `--`). Open the HTML report with `npm run test:e2e:show-report`. The `npm version` release script runs `npm run test:e2e -- --project=e2e` after PHPUnit; keep the Docker e2e stack up (`WP_URL` default `http://localhost:8890`).

**Spec prefixes** (`fc-e2e-temp.mdc`): all suite files use `feature-`, `flow-`, `compat-plugin-`, or `compat-theme-`; infra uses `e2e-`. Default **`e2e`** project: `e2e/playwright.projects.js` (`flow-place-order.spec.js` in CI). `flow-checkout` is per-theme regression (separate project).

- Theme matrix: `npm run test:e2e -- flow-checkout --project=flow-checkout`
- One theme: `E2E_THEME=storefront npm run test:e2e -- flow-checkout --project=flow-checkout`
- Pinned theme: `E2E_THEME=storefront@4.6.0` or `E2E_THEMES=shoptimizer@3.9.0`
- Pinned WooCommerce for a run: `E2E_WC_VERSION=9.8.0 npm run test:e2e -- …`
- Compat plugin versions: `E2E_PLUGINS=woocommerce-germanized@3.16.0` (see `fc-e2e-temp.mdc`)
- Output: `e2e/temp/flow-checkout/<theme>/run-log.md`

When `fluid-checkout-standards` is a sibling, `scripts/plugins-cache.sh` uses its plugins-cache CLI. Without that checkout, the script downloads the pinned WooCommerce zip into the same `plugins-cache/{slug}/{version}` layout. A WooCommerce beta or release candidate comes from the public GitHub release. Do not commit `.env` or a token.

`e2e/`, `tests/`, and `.github/` are excluded from the plugin zip.
