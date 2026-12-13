# Express Exhibit Importer 0.0.8

Author: Tyler M. James. License: GPL-3.0-or-later.

**Experimental and under active development. Not recommended for production use.** This module targets Omeka S 4.1.1 and imports selected Omeka.net exhibition content into private Omeka S sites. Review all previews, created pages, media, accessibility details, and navigation manually.

## Installation

Place the module in `modules/ExpressExhibitImporter` within an Omeka S installation, install it under Admin > Modules, and open it as a global administrator. PHP cURL and DOM are required; resource matching uses existing Classic Importer tables and imported items.

## Current functionality and limitations

- Discovers exhibitions and candidate page links from public Omeka.net HTML. Discovery is heuristic and may be incomplete; only HTTPS Omeka.net roots are accepted and redirects are not followed.
- Previews extracted text, images, captions, links, layouts, and original-to-local item matches. Creation supports selected layouts and requires unambiguous item mappings and exactly one media file per matched item. Review accessibility warnings and extracted content.
- Creates individual pages or batches on private sites after confirmation. Batch preflight checks supported pages and duplicate slugs; a batch is limited to 12 pages and is not atomic. Landing-page extraction is paragraph-only. Inspect partial results before retrying; rollback is not available.
- Previews and can apply experimental nested navigation for existing batch-imported pages on private sites after explicit confirmation. Automatic navigation and homepage behavior have **not** been verified by runtime testing. Check the site navigation editor and homepage manually.

The initial development commit reports a successful five-page batch migration using eleven existing media attachments. This is a reported development milestone, not a guarantee of compatibility with other exhibitions. Expanded layout support, import history, rollback, navigation verification, and security testing remain development priorities.

The interface retains development-specific defaults for a source site and original item ID. Replace them with values appropriate to your own import.
