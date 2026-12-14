# Joulefish Simplify Plugin for Antragsgrün

Integrates the [Joulefish Simplification API](https://simplify-joulefish.fn.deploybase.eu) into Antragsgrün to generate accessible language versions of motions directly into designated motion sections:
- **Einfache Sprache** (Plain Language, DIN ISO 24495-1 / DIN 8581-1)
- **Leichte Sprache** (Easy-to-Read Language, DIN SPEC 33429:2025-03)

## Features

- **Automatic Section Autofill (`ModuleBase::fillEmptyMotionSectionsContent`)**: When a motion is saved with designated empty simplified-language sections (e.g., *Einfache Sprache* / *Plain Language* or *Leichte Sprache* / *Easy Read*), the plugin automatically generates and populates them via Antragsgrün's `SectionAutofill` pipeline, marking them as plugin-generated (`joulefish_simplify`) without ever overwriting already-populated or manually edited sections.
- **Submitter Review Step (`createconfirm`)**: Before finalizing a draft motion on the confirmation screen, submitters can inspect auto-generated simplified-language sections, accept them as-is, edit them inline, regenerate them, or discard optional sections (respecting `REQUIRED_YES` and `maxLen` validation).
- **Single Source of Truth**: Generated and reviewed simplified texts are stored directly in `MotionSection` records and rendered by Antragsgrün's standard motion views—there is no separate reader-side cache or on-demand API trigger.

## Activation

### Option 1: Via `config.json`

Add `"joulefish_simplify"` to the `"plugins"` array:

```json
{
    "plugins": [
        "joulefish_simplify"
    ]
}
```

### Option 2: Via Docker Environment Variable

In `docker-compose.yml` or `.env`:

```yaml
environment:
  - PLUGINS=joulefish_simplify
```

## Configuration

Configuration values are resolved in the following priority order:

1. **Environment Variables**:
   - `JOULEFISH_API_URL`: Custom API endpoint (defaults to `https://simplify-joulefish.fn.deploybase.eu`)
   - `JOULEFISH_API_KEY`: API authentication key (optional Bearer token)

2. **Local Configuration File (`plugins/joulefish_simplify/config.json`)**:
   ```json
   {
       "apiUrl": "https://simplify-joulefish.fn.deploybase.eu",
       "apiKey": "your-api-key-here",
       "sectionTitles": {
           "plain": ["Einfache Sprache", "Plain Language"],
           "easy": ["Leichte Sprache", "Easy Read"]
       }
   }
   ```

3. **Built-in Defaults**:
   Uses `https://simplify-joulefish.fn.deploybase.eu` with public anonymous access and built-in multilingual section title matching.

## `Motion.extraData` Usage

- `joulefish_reviewed` (`array<int, string>`): Maps `sectionId => sha1($section->getData())` for auto-generated sections that a submitter explicitly accepted verbatim during review on `createconfirm`. Because `MotionSection::setData()` preserves the `autofill` metadata marker when content is unchanged, this hash records submitter approval and automatically invalidates if the section content is later regenerated, edited, or discarded.
- No simplified text content is cached in `extraData`; `MotionSection` is the sole source of truth.

## Architecture

- `Module.php`: Plugin entry point extending `app\plugins\ModuleBase`. Implements `fillEmptyMotionSectionsContent()`, registers the `joulefish_simplify/review/handle` route, and registers `LayoutHooks`.
- `SectionSimplifier.php`: Identifies designated empty simplified-language sections, collects source text from populated non-target sections, and maps API results back to `sectionId => html`.
- `SectionReviewService.php`: Handles submitter review actions (`accept`, `update`, `discard`, `regenerate`), permission checks, and `REQUIRED_YES` / `maxLen` validation.
- `JoulefishClient.php`: Guzzle-based API client with safe error handling and Markdown-to-HTML conversion.
- `LayoutHooks.php`: Hooks into `endPage()` on `MotionController::actionCreateconfirm` to render the submitter review panel.
- `controllers/ReviewController.php`: Authenticated CSRF-protected endpoint for submitter review actions on draft/editable motions.
- `views/review_panel.php`: Bootstrap 3 UI for inspecting, editing, accepting, regenerating, and discarding simplified sections before submission.
