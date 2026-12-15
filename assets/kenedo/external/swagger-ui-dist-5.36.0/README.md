# swagger-ui-dist 5.36.0 (vendored)

Swagger UI for the API reference page at `/cbx-api/v1/docs`
(`ConfigboxOpenApiHelper::renderSwaggerPage()`). Served from the component, so the page makes no
third-party requests.

| | |
|---|---|
| Source | npm registry, `https://registry.npmjs.org/swagger-ui-dist/-/swagger-ui-dist-5.36.0.tgz` |
| Tarball integrity | `sha512-Lt6/Kb0gXmLdiabLhvso4VdJP9V7qJWB0zh0gzeXUV3+CMOTzMmvpJRSXN7EAjfwixwmoi9ezDbLHiexC7lA9A==` (matches the registry's `dist.integrity`) |
| Licence | Apache-2.0 (`LICENSE`, `NOTICE`; bundled third-party notices in `swagger-ui-bundle.js.LICENSE.txt`) |

Only what the page loads is kept: `swagger-ui-bundle.js` and `swagger-ui.css` (both already
minified by upstream), plus the licence files. The source maps are left out, so a browser's dev
tools report a missing `.map` - harmless. `build/minify-js.sh` / `minify-css.sh` skip everything
under `external/`, and `tools/make-package.sh` ships the folder as it is.

## Updating

1. In a fresh empty directory: `npm pack swagger-ui-dist@<version>`.
2. Compare the tarball's hash with the registry's:
   `npm view swagger-ui-dist@<version> dist.integrity` against
   `echo "sha512-$(openssl dgst -sha512 -binary swagger-ui-dist-<version>.tgz | openssl base64 -A)"`.
3. Unpack (`tar -xzf …`) and copy the five files above into a new `swagger-ui-dist-<version>/`
   next to this one; delete the old folder.
4. Bump `ConfigboxOpenApiHelper::SWAGGER_UI_VERSION` - the folder name is built from it.
5. Open `/cbx-api/v1/docs` and check the reference renders.
