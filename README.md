# Express Exhibit Importer 0.0.9.4

Author: Tyler M. James. License: GPL-3.0-or-later.

**Experimental and under active development. Not recommended for production use.** This module targets Omeka S 4.1.1 and imports selected Omeka.net exhibition content into private Omeka S sites. Review all previews, created pages, media, accessibility details, and navigation manually.

## Installation

Place the module in `modules/ExpressExhibitImporter` within an Omeka S installation, install it under Admin > Modules, and open it as a global administrator. PHP cURL and DOM are required; resource matching uses existing Classic Importer tables and imported items.

## Current functionality and limitations

- Discovers exhibitions and candidate page links from public Omeka.net HTML. Exhibition directories are scanned across bounded pagination, relative and absolute exhibition links are accepted within the source host, and duplicate links are removed in document order. Source-reported and successfully discovered counts are displayed, with an incomplete-discovery warning. Discovery remains bounded and heuristic; only HTTPS Omeka.net roots are accepted. Up to five redirects are followed manually, restricted to the same hostname, HTTPS port 443, public IPv4 addresses and the original directory or exhibition. Directory URLs may only use a `page` query parameter; exhibition URLs cannot have queries. Credentials and cookies are not forwarded.
- Previews extracted text, images, captions, links, layouts, and original-to-local item matches. Creation supports selected layouts and requires unambiguous item mappings and exactly one media file per matched item. Review accessibility warnings and extracted content.
- Detects external iframes during extraction and batch preflight. Knight Lab TimelineJS is recognized only at `https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html`; its `source`, `font`, `lang`, `initial_zoom`, and `height` configuration is validated and preserved in an accessible link fallback. Unknown providers, paths, query parameters, and temporary signing credentials are not trusted. Each external embed requires separate administrator review before creation. Unsupported embeds are reported as lost content, and pages with no remaining substantive content are blocked. No external URL is fetched server-side.
- Omeka S page creation uses native page title, grid, media, and HTML blocks. This importer does not emit iframes or relax HTML Purifier: the supported page-block path provides no provider-aware, secure external-embed block, and iframe markup is removed by sanitization. TimelineJS therefore remains an explicit, reviewed link rather than an inline interactive frame. Runtime behavior and accessibility of the fallback still require verification in Omeka Test Center.
- Creates individual pages or batches on private sites after confirmation. Batch preflight checks supported pages and duplicate slugs; a batch is limited to 12 pages and is not atomic. Landing-page extraction is paragraph-only. When an exhibition root redirects to a content page, that page is imported once as content rather than as a separate landing page, and serves as the navigation root. Other candidate pages that redirect to a different path block batch creation for manual review. Inspect partial results before retrying; rollback is not available.
- Previews and can apply experimental nested navigation for existing batch-imported pages on private sites after explicit confirmation. Nested navigation and frontend rendering were verified in the runtime test described below; homepage behavior has not been verified. Check the site navigation editor and homepage manually.

## Runtime testing

Version 0.0.9.4 embedded-content validation and fallback have automated coverage but have not yet been verified in Omeka Test Center. Verify the destination HTML block sanitization, external link behavior, and administrator review workflow in Omeka S 4.1.1.

Version 0.0.9.1 redirect handling has automated coverage but has not yet been verified in Omeka Test Center.

Version 0.0.9 was successfully runtime-verified against the source directory. The source contained 19 exhibitions: 17 publicly available and two private. The module discovered all 17 public exhibitions and accurately reported the unauthenticated source count. Independent cURL checks confirmed the directory count and HTTP 404 responses for the private exhibitions; the project lead subsequently confirmed their private status in the source administrative dashboard. No discovery bug was demonstrated. The module respects source visibility restrictions and currently supports publicly accessible exhibitions only.

Version 0.0.8 was successfully tested with Omeka S 4.1.1 in a Windows XAMPP development environment, using the Researching the Redwoods exhibition source and a private destination test site. The Books: Rare and Local exhibition migration created five native Omeka S pages, resolved eleven existing media attachments, and prepared eighteen native content blocks. It preserved exhibition narratives, captions, and curator attribution, and reconstructed native grid layouts and multi-image galleries.

The test also verified duplicate page prevention, recognition of an existing exhibition navigation hierarchy, reconstruction of nested exhibition navigation, preservation of the existing Browse navigation link, and frontend navigation rendering and functionality. These are runtime results for this test case, not a guarantee of compatibility with other exhibitions.

## Known limitations

- Only publicly accessible exhibitions are supported; the module respects source visibility restrictions. Discovery is heuristic, and network or page-layout changes can affect results.
- Image orientation issues were observed in the local thumbnail-generation environment.
- Alternative text requires human review.
- Automatic rollback is not yet implemented.
- StoryMapJS, mapping, and video embeds are not supported. External embeds are never rendered as iframes; unsupported content requires source-page review.
- Broader pagination, compatibility, regression, security, and accessibility testing remain outstanding.

## Automated tests

Run the standalone synthetic-fixture tests with `php test/exhibition_discovery_test.php`, `php test/redirect_test.php`, `php test/source_transport_test.php`, and `php test/embedded_content_test.php`.

The interface retains development-specific defaults for a source site and original item ID. Replace them with values appropriate to your own import.
