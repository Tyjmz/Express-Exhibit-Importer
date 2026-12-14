# Offline runtime safeguard testing — Windows XAMPP

**TEST ONLY: do not merge, package, release, or deploy this branch to production.**
It is based on `062d156`. Its controller factory always selects the offline
harness; it has no normal/live transport mode. It requires a direct loopback
connection, rejects common proxy headers, limits writes to explicitly listed
site IDs, and requires JSON configuration outside both the web root and module
directory. The deliberately failing GitHub
Actions workflow is a warning; repository branch protection must require it to
block merging. These safeguards cannot prevent an administrator from overriding
checks or manually shipping files.

The fixture never performs a source HTTP request or DNS lookup. It still uses the
real Omeka database, API, page creation, matching, templates, and administrator
session. This harness
does not validate live HTTP transport, DNS, rate-limit behavior, or live source
content. It does not modify source records or media. The fixture's original-page
links are disabled in this branch.

## 1. Prepare an isolated Test Center

1. Use a separate Windows XAMPP/Omeka S 4.1.1 Test Center installation with PHP
   8.1 or later and a
   **disposable copy** of its database and media files. Do not point the test
   installation at a production database. Back up the test copy before testing.
   Restrict Apache access to the local machine; do not use a reverse proxy or
   expose the installation on a LAN. Use a global administrator account.
2. Stop Apache. Move the existing `modules\ExpressExhibitImporter` directory
   **outside** the Omeka `modules` directory; do not delete it. In PowerShell,
   replace the example path with the actual isolated Omeka root:

   ```powershell
   cd C:\xampp\htdocs\omeka-s\modules
   git clone --single-branch --branch test/offline-runtime-safeguards-062d156 https://github.com/Tyjmz/Express-Exhibit-Importer.git ExpressExhibitImporter
   cd ExpressExhibitImporter
   git log -1 --oneline
   git merge-base HEAD 062d156
   ```

   The merge base must be `062d156cf588842b0f44256ae49db9c81c30220a`.
   The test-only commit is a descendant, not the original commit itself.
3. In `C:\xampp\apache\conf\httpd.conf`, ensure `mod_env` is enabled (the
   `LoadModule env_module modules/mod_env.so` line is not commented) and add:

   ```apache
   SetEnv EEI_RUNTIME_TEST_CONFIG "C:/xampp/eei-runtime/config.json"
   ```

   Use a directory outside Apache's actual `DocumentRoot` and outside the
   module. If another Apache configuration overrides the document root, use
   that effective root when choosing the path. Create `C:\xampp\eei-runtime`.
   Restrict its file permissions to the test administrator and Apache account.
   The path is not a secret, but the file must not be web-accessible.
4. Create `C:\xampp\eei-runtime\config.json` (UTF-8 **without BOM**) with:

   ```json
   {
     "acknowledgement": "OFFLINE TEST ONLY",
     "source": "https://YOUR-SOURCE.omeka.net",
     "item_id": 42,
     "site_ids": [11, 12, 13, 14],
     "scenario": "approval"
   }
   ```

   Replace the source with the **lowercase exact source root** used by the
   existing Classic Importer mapping, `42` with its positive original item
   ID, and the sample `site_ids` with the numeric IDs of the private disposable
   test sites you created in this Test Center (their IDs appear in their admin
   URLs). Only those site IDs may be used.
   Do not include an `/api` suffix or trailing slash. This hostname is used
   only as the mapping key and fixture identity; it is not contacted. Valid
   scenarios are `approval`, `preflight-budget`, `creation-budget`, and
   `partial-batch`. Edit only this JSON file to switch scenarios; it is read on
   each request. Keep it unchanged between a preflight and its submission.
5. Start Apache. Open the isolated Omeka installation using `127.0.0.1`, not a
   remote hostname, and sign in. Both Apache's server address and the browser's
   client address must be `127.0.0.1` or `::1`; proxy headers are rejected.
   If Omeka redirects to a configured hostname, configure the **test copy** to
   use its loopback URL. If the harness reports missing configuration, verify
   Apache loaded `mod_env`, the environment setting, JSON, effective document
   root and direct loopback connection; do not bypass the gate.
6. Confirm the module admin page displays **OFFLINE RUNTIME TEST ONLY** and
   the configured scenario. The normal maximum is 80 requests, but the banner
   count says the test scenario can lower it.

## 2. Required mapping and fixture URLs

The database copy must already have Classic Importer tables and exactly one
`omekaimport_record` mapping for the chosen `(source + /api, item_id)`, or an
equivalent `/api/` endpoint, to one existing local item. That item must own
exactly **one image media**. Use the module's **Check item mapping** with the
configured source and item ID, and inspect that local item's media list in
Omeka. Record the original item ID, local item ID, and media ID. Do not create
or change a mapping on the live source. If no suitable mapping exists, use a
different previously imported item or a disposable database copy with a valid
existing mapping; do not continue with an ambiguous or multi-media mapping.

The fixture serves an exhibition root and one child page and returns an empty
Classic Files API response. Therefore the selected local image is a **non-exact
fallback**, not verified against the synthetic image. The test deliberately
attaches that existing image; it does not alter the image itself.

With the same JSON file, generate local admin links in PowerShell (adjust the
Omeka base URL if needed):

```powershell
$c = Get-Content C:\xampp\eei-runtime\config.json -Raw | ConvertFrom-Json
$base = 'http://127.0.0.1/omeka-s/admin/express-exhibit-importer'
$src = [uri]::EscapeDataString($c.source)
$root = [uri]::EscapeDataString('/exhibits/show/eei-safety-fixture')
$page = [uri]::EscapeDataString('/exhibits/show/eei-safety-fixture/image')
"Single preview: $base`?source=$src&mode=preview&page=$page"
"Batch preflight: $base`?source=$src&mode=batch&exhibit=$root"
```

Paste these links into the same signed-in browser. Select a private site in
the UI. Do not use discovery, navigation or source links: other source paths
and navigation operations are intentionally rejected. A private site's
navigation remains untouched by page creation.

## 3. Run scenarios

Use separate, empty **private** sites for the single-page approval, batch
approval, and partial-batch tests. Record each site's page IDs and navigation
before and after. Slugs are deterministic; an existing fixture page blocks a
repeat. No scenario should change navigation.

### Single-page approval (`approval`)

1. Open the single preview link. Confirm the recorded original/local item and
   media IDs, **Single-media fallback (no matching file metadata)**, and the
   separate checkbox stating that file identity was not verified.
2. Select the destination and general confirmation but leave media approval
   unchecked. Browser validation should prevent submission. For the server
   check, use F12 developer tools to remove the media checkbox's `required`
   attribute, leave it unchecked, and submit the same form. Expect
   **“Review and explicitly approve every non-exact single-media fallback before creating the page.”**
   Verify zero new pages.
3. Open a fresh preview, check both confirmations, and create. Verify one new
   page and its attachment media ID. Approval is not proof of file identity.

### Batch approval (`approval`)

1. Open batch preflight in a different private site. Confirm both the landing
   and image rows, the recorded IDs, fallback method, and separate media
   approval. Leave it unchecked and submit after removing its browser
   `required` attribute as above. Expect the same approval error ending
   **“before creating pages.”** Verify zero new pages.
2. Run a fresh preflight, approve both confirmations, and create. Verify two
   pages and the image page's media ID. Confirm navigation is unchanged.

### Preflight request budget (`preflight-budget`)

Open batch preflight in an empty private site. The harness limits **batch
preflight** to one simulated request. Expect **“Operation source request limit
exhausted. Operation interrupted. No new page was created. Run a new preflight
before retrying.”** The simulated count is 1; no creation form or page should
exist. This is a reduced-budget test, not a test of reaching the real limit 80.

### Creation revalidation budget (`creation-budget`)

In an empty private site, run batch preflight and approve the fallback.
Preflight uses the normal budget; the create request gets a one-request budget.
Submit the form. Fresh revalidation should stop with the same request-limit
diagnostic and count 1, with **zero pages created**. Switch to `approval` and
run a new preflight before retrying.

### Partial batch and navigation (`partial-batch`)

In another empty private site, record navigation and run a batch preflight.
Approve both confirmations and create. Immediately after the first actual page
write, the harness replaces the operation budget with an expired budget. The
next loop check must report **“Operation time budget exhausted”**, **“Some
pages were created; inspect the batch results before retrying”**, and one
created page ID. Verify that ID exists, no second page was created, and
navigation is unchanged. Writes are sequential, not atomic. Do not blindly
retry; preserve and inspect the partial state first.

For each scenario record the scenario, site, IDs, count, exact alert and
pass/fail. Never include credentials or session tokens in screenshots or logs.
An unexpected result is a failure, not a runtime pass.

## 4. Cleanup

Stop Apache. Remove the test module directory, restore the original module
directory, remove the `SetEnv` line and the local JSON file, then restart
Apache. Restore or discard only the disposable test database and media copy;
do not delete or alter original media. If keeping the test site, inspect and
remove only the specifically recorded fixture pages using Omeka, and verify
navigation. Confirm the restored module is the intended non-test build and the
test-only banner is gone. Never copy the harness or its controller factory into
a release.
