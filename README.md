# Express Exhibit Importer 0.0.2
Author: Tyler M. James. GPL-3.0-or-later.
Experimental read-only prototype targeting Omeka S 4.1.1. Extract the ExpressExhibitImporter folder into modules, install in Admin > Modules, then open the module as global administrator. Test source https://rnp.omeka.net and original item 308 (expected local item 471 in the development database). Discovery uses public HTML links, not API credentials. Only HTTPS Omeka.net roots are accepted. Directory pagination and candidate page discovery are heuristic and may be incomplete. No redirects, page creation, content extraction, or automatic attachment matching yet. Requires cURL and DOM; mapping requires Classic Importer tables. No database schema changes. PHP syntax checked; not integration-tested in Omeka S.

## 0.0.3
Read-only page and landing-page content preview, candidate block classes, escaped HTML, image URLs and alt attributes, links, and explicit item-link mapping. No remote HTML is rendered. Container heuristics may include navigation; captions remain in extracted text/HTML. No page creation. Runtime testing required.

## 0.0.4
Recognizes exhibit-scoped item links, excludes them from candidate pages, reports attachment captions when uniquely associated and layout classes. Parent item matching only; exact media matching and page creation are not implemented. Read-only.

## 0.0.6
Native grid page layout and block layout data; page title, 5/7 media/text pairs, gallery thumbnails, hidden attachment titles. Private-site single-page creation only. Existing pages are never overwritten. Runtime API layout hydration and multi-image galleries require testing.

## 0.0.7.1 experimental batch
Private sites only. Preflight checks landing-page links and supported child layouts; landing extraction is paragraph-only. Batch slugs include source hash and differ from single-page slugs. Sequential creation is not atomic; inspect results on failure. No navigation or rollback yet. Maximum 12 pages.

## 0.0.7.2
Allow absent captions as empty strings; retain blocking for ambiguous caption associations and missing item mappings. Distinguish these errors in preflight. Existing single-media restriction remains.

## 0.0.8
Preview navigation for existing batch-imported pages on private sites. Appends a nested exhibition only when none of its pages are already linked; recognizes existing matching hierarchy and blocks conflicts. Explicit confirmation required. Uses partial site API update; verify homepage behavior in runtime. Source discovery remains limited to landing links. No landing directory or rollback yet.
