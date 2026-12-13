# Changelog

## 0.0.8 (experimental)

- Added preview and confirmed application of nested navigation for existing batch-imported pages on private sites, with conflict checks. Runtime verification of automatic navigation and homepage behavior remains outstanding.
- Organized the module metadata, configuration, controller, and view into their Omeka S module directories.
- The initial public development commit records a successful batch migration of five pages using eleven existing media attachments. This is a reported test of that particular exhibition, not independent verification of other imports or navigation.

## Earlier development milestones

The repository's earlier documentation records these implemented milestones; their version headings do not establish that each feature passed runtime testing.

- 0.0.2-0.0.4: Exhibition and page discovery, content previews, original-item mapping, and caption and layout detection.
- 0.0.6: Experimental private-site page creation using native grid layouts and existing media.
- 0.0.7.1: Private-site batch creation with preflight checks and duplicate-slug prevention.
- 0.0.7.2: Allow missing captions while blocking ambiguous captions and missing item mappings.
