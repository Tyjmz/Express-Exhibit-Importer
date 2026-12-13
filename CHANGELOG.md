# Changelog

## 0.0.8 (experimental)

- Added preview and confirmed application of nested navigation for existing batch-imported pages on private sites, with conflict checks. Homepage behavior remains unverified.
- Organized the module metadata, configuration, controller, and view into their Omeka S module directories.
- Runtime testing on Omeka S 4.1.1 in a Windows XAMPP development environment migrated the Books: Rare and Local exhibition from Researching the Redwoods to a private destination test site. The test created five native pages, resolved eleven existing media attachments, and prepared eighteen native content blocks. It preserved narratives, captions, and curator attribution, and reconstructed native grid layouts and multi-image galleries.
- Runtime testing verified duplicate page prevention, recognition of an existing exhibition navigation hierarchy, reconstruction of nested exhibition navigation, preservation of the existing Browse navigation link, and frontend navigation rendering and functionality. These results apply to the tested exhibition and do not establish compatibility with other imports.
- Known limitations: discovery identified 17 of the 19 exhibitions reported by the source website; image orientation issues were observed in the local thumbnail-generation environment; alternative text requires human review; and automatic rollback is not yet implemented. Broader compatibility, security, and accessibility testing remain necessary.

## Earlier development milestones

The repository's earlier documentation records these implemented milestones; their version headings do not establish that each feature passed runtime testing.

- 0.0.2-0.0.4: Exhibition and page discovery, content previews, original-item mapping, and caption and layout detection.
- 0.0.6: Experimental private-site page creation using native grid layouts and existing media.
- 0.0.7.1: Private-site batch creation with preflight checks and duplicate-slug prevention.
- 0.0.7.2: Allow missing captions while blocking ambiguous captions and missing item mappings.
