# Express Exhibit Importer Development Guidelines

## Project Identity

- **Project:** Express Exhibit Importer
- **Author and project lead:** Tyler M. James
- **License:** GPL-3.0-or-later
- **Target platform:** Omeka S 4.1.1
- **Development status:** Experimental
- **Mission:** Provide free and open-source exhibition migration tools for libraries, museums, archives, and cultural heritage institutions.

## Development Principles

- Prioritize native Omeka S functionality.
- Preserve original archival resources and curatorial content.
- Avoid unnecessary external dependencies and paid services.
- Prioritize accessibility, security, maintainability, and data integrity.
- Never modify original archival media during exhibition migration.
- Never invent missing metadata, captions, or alternative text.
- Require explicit confirmation before operations that modify destination content.

## Repository Maintenance

For every approved feature or bug fix:

- Update relevant source files.
- Maintain the correct Omeka S module directory structure.
- Update `CHANGELOG.md`.
- Update `README.md` when functionality changes.
- Keep version numbers consistent across applicable files when a version increment is authorized.
- Perform PHP syntax validation and available automated tests.
- Document known limitations and unresolved issues.
- Clearly distinguish automated validation from actual Omeka S runtime testing.

## GitHub Workflow

- Use separate development branches.
- Submit changes through pull requests.
- Never merge pull requests without project lead approval.
- Never publish releases without authorization.
- Preserve existing working functionality.
- Avoid unrelated refactoring.
- Do not commit credentials, API keys, database dumps, or private institutional information.

## Testing

All experimental builds must be tested in the local Omeka Test Center before being considered suitable for production.

Do not claim that a feature has passed runtime testing unless the project lead has confirmed the results.

## Development Coordination

Implementation tasks will be provided through detailed prompts containing requirements, constraints, expected behavior, and acceptance criteria.

Do not independently expand the scope of assigned tasks. Report additional recommendations separately.
