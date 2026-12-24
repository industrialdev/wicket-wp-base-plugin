# Changelog

All notable changes to this plugin are documented in this file.
This project adheres to [Semantic Versioning](https://semver.org/).

<!-- new releases inserted below this line -->

## [2.17.2] - 2026-12-24

### Fixed
- **memberships:** harden membership lookup inputs (WWID-3432)
- **memberships:** return MDP errors from membership lookup (WWID-3432)


## [2.17.1] - 2026-12-17

### Fixed
- **connections:** harden connection pagination per review (WWID-3416)
- **connections:** paginate active person-org lookup (WWID-3416)


## [2.17.0] - 2026-12-15

### Added
- relay Cloudways Breeze varnish purges to real Varnish listener (WWID-3151)

### Fixed
- **purge-relay:** address PR #93 review feedback (WWID-3151)


## [2.16.3] - 2026-12-15

### Fixed
- **memberships:** preserve active check default and call helper directly
- **memberships:** filter active org membership checks via hook


## [2.16.2] - 2026-12-10

### Fixed
- **deps:** bundle Illuminate 12 and Carbon 3.15.2 via updated SDK


## [2.16.1] - 2026-12-10

### Fixed
- **vendor:** align bundled guzzle with site psr7 (WWID-3024)


## [2.16.0] - 2026-12-02

### Added
- **inspector:** add Groups tab and group UUID CSV rows (WWID-3154)


## [2.15.4] - 2026-11-25

### Fixed
- **roles:** keep the WordPress email when the person has no MDP login (WWID-3114)


## [2.15.3] - 2026-11-25

### Fixed
- send force_destroy when deleting an organization membership

### Maintenance
- sync PR template stub with agent-first spec


## [2.15.2] - 2026-11-20

### Fixed
- **components:** escape reflected query values in search and filter forms


## [2.15.1] - 2026-11-17

### Fixed
- **settings:** reword secret note to say a value is currently saved
- **settings:** clarify secret note and bust admin CSS cache
- **settings:** match secret field width and italicize saved note
- **settings:** stop rendering Wicket secrets in admin settings


## [2.15.0] - 2026-11-12

### Fixed
- **rest:** reject a non-string personUuid in grant-org-editor
- **orgss:** restore legacy event token and close remaining fetch gaps
- **orgss:** keep flagged org meta when the role grant fails
- **orgss:** interpolate org-create error message and guard double-submit
- **orgss:** reset overlay state on network failures and escape path token
- **rest:** validate org uuids and bind flag grants to purchased orgs
- **orgss:** clear isLoading before new-org connect hand-off
- **rest:** harden org-connect flow per peer review
- **rest:** address WWID-2908 review notes on parent-org flow
- **rest:** close the client-uuid family of holes in legacy routes (WWID-2908)
- **rest:** require connection ownership before terminate (WWID-2908)

### Maintenance
- **orgss:** apply php-cs-fixer to org-search-select


## [2.14.0] - 2026-11-10

### Added
- AutomateWoo synced role rule and per-person tier role sync (WWID-2821)

### Fixed
- change no roles until the MDP fetches succeed in sync_wicket_data_for_person (WWID-2821)


## [2.13.1] - 2026-11-09

### Fixed
- **woo:** email-scope AW admin-update vetoes (WWID-2985)


## [2.13.0] - 2026-11-03

### Added
- **components:** accept widget config on widget-prefs-person

### Fixed
- **components:** emit widget-prefs-person connection options as strings


## [2.12.0] - 2026-11-03

### Added
- **woocommerce:** per-product blocks and product_desc in order touchpoints (WWID-2728)

### Fixed
- **woocommerce:** fall back to the product when a variation's parent can't load (WWID-2728)

### Documentation
- adopt the stack PR template format #norelease
- state the atlas knowledge-base rule in AGENTS.md
- streamline AGENTS.md and link atlas conventions
- flatten end-user docs and link from README

### Maintenance
- **docs:** move engineering docs to atlas (A0012)

### Other
- Clarify context array in order touchpoint documentation


## [2.11.2] - 2026-10-23

### Fixed
- **person:** stop fataling when the MDP person is missing


## [2.11.1] - 2026-10-16

### Fixed
- **helpers:** pass extra attributes on service identity create (WWID-2773)


## [2.11.0] - 2026-10-16

### Added
- **woocommerce:** hide subscription info table in order emails by default (WWID-2726)


## [2.10.0] - 2026-10-15

### Added
- **settings:** deprecate base Membership Categories and defer to Wicket Memberships

### Changed
- **settings:** share the Wicket Memberships availability check and settings link

### Fixed
- **settings:** clarify when the deprecated Membership Categories still applies

### Documentation
- reword capability comment and fix the conventions anchor


## [2.9.1] - 2026-10-15

### Fixed
- **blocks:** wrap frontend output in the block wrapper (WWID-2576)
- **blocks:** show modal content below the trigger in the editor


## [2.9.0] - 2026-10-13

### Added
- **orgss:** add org card display toggles (WWID-2710)


## [2.8.0] - 2026-10-07

### Added
- **blocks:** add wicket/modal ACF block (WWID-2576)

### Fixed
- **modal:** wire aria-labelledby, style title, de-dupe anchor ids (WWID-2576)


## [2.7.13] - 2026-10-05

### Added
- rework inspector UX for implementators (WWID-2663)
- add json and csv downloads to API data explorer (WWID-2663)
- add MDP API data explorer and schema scopes to inspector (WWID-2663)
- extend schema inspector with tenant data views, slug CSV (WWID-2663)

### Fixed
- align slugs CSV comm and resource_type rows with the documented contract (WWID-2663)

### Maintenance
- cap inspector container at 1680px (WWID-2663)


## [2.7.12] - 2026-10-02

### Added
- hidden MDP schema inspector at ?mdp_schemas (WWID-2663)

### Fixed
- harden schema inspector gate, fetch, and caching (WWID-2663)

### Maintenance
- **ci:** fail closed when main moves before release push


## [2.7.11] - 2026-09-25

### Fixed
- **helpers:** return type-validation WP_Error before PATCH (WWID-2629)


## [2.7.10] - 2026-09-24

### Added
- add wicket_get_membership_by_uuid() to resolve a membership by MDP UUID

### Fixed
- **helpers:** guard empty UUID in wicket_get_membership_by_uuid()


## [2.7.9] - 2026-09-22

### Fixed
- drop orphan is_auto_renew capability keys from registry


## [2.7.8] - 2026-09-22

### Fixed
- **org:** no current-user fallback on order-scoped lookups (WWID-2605)


## [2.7.7] - 2026-09-21

### Fixed
- exempt AutomateWoo manual workflows from admin email blocker


## [2.7.6] - 2026-09-16

### Added
- **memberships:** support autorenew on organization membership updates


## [2.7.5] - 2026-09-09

### Fixed
- close remaining strict_types boundaries
- **helpers:** strict_types edge guards, arm helper-schemas
- **helpers:** decode MDP error bodies safely under strict_types


## [2.7.4] - 2026-09-09

### Added
- add override filters for bundle-member MDP existence check and assign


## [2.7.3] - 2026-09-08

### Maintenance
- **WWID-1939:** remove Zone.Identifier NTFS metadata files from FontAwesome assets


## [2.7.2] - 2026-09-08

### Added
- add wicket_pre_create_bundle_membership override filter


## [2.7.1] - 2026-09-08

### Other
- card-event.php and card-featured.php: wrapper loosened past the badge condition
- card-listing.php: badge wrapper now renders on every listing card
- related-events.php: second card-event call never gets the badge
- Show the "restricted" badge in the specific components


## [2.7.0] - 2026-09-04

### Changed
- **helpers:** sort unsorted helpers into domain files and delete helper-unsorted


## [2.6.15] - 2026-09-03

### Fixed
- **orgss:** guard falsy api client, move helper out of unsorted
- **orgss:** drop deleted organizations from org search results


## [2.6.14] - 2026-09-02

### Fixed
- **groups:** keep API error message a string, errors in data


## [2.6.13] - 2026-09-02

### Performance
- cache touchpoint service ID lookups


## [2.6.12] - 2026-09-01

### Fixed
- json-encode org_id into org-search-select inline script
- default org-search-select org_id for zero-connection people


## [2.6.11] - 2026-08-28

### Fixed
- prevent recursive save on org meta write, fix remaining HPOS read
- let callers opt orders out of auto org assignment


## [2.6.10] - 2026-08-28

### Fixed
- **orgss:** re-sync footer visibility after GF render passes


## [2.6.9] - 2026-08-25

### Fixed
- check for existing MDP bundle membership before creating one


## [2.6.8] - 2026-08-25

### Added
- **woo:** audit-level decision trail for the email blocker

### Fixed
- **woo:** cover generic triggers and tier blocker log levels
- **woo:** scope AutomateWoo marker to the changed transition
- **woo:** carry admin context into async AutomateWoo validation

### Maintenance
- remove tracked .DS_Store files


## [2.6.7] - 2026-08-24

### Added
- register capability key for person_membership is_auto_renew
- **memberships:** accept is_auto_renew on individual membership MDP calls

### Fixed
- type-hint is_autorenew as ?bool on individual membership MDP helpers


## [2.6.6] - 2026-08-24

### Fixed
- resolve the MDP person for order touchpoints instead of trusting user_login
- stop TEC's CSV importer re-importing a batch of rows


## [2.6.5] - 2026-08-21

### Fixed
- **roles:** scope purchase role sync to buyer sessions only
- **roles:** sync WP roles when a membership purchase completes


## [2.6.4] - 2026-08-20

### Fixed
- **orgss:** dedupe hidden field vs GF owner + harden POST echo (WWID-2255)
- **orgss:** drop duplicate hidden input, escape POST echo


## [2.6.3] - 2026-08-20

### Changed
- default event data keys explicitly in the purchase payload builder

### Fixed
- match order attendees by postmeta, not the tickets data API
- build TEC registration touchpoints from attendee posts


## [2.6.2] - 2026-08-20

### Fixed
- keep requiredResources arrays intact in widget profile components

### Documentation
- add PR description template #norelease

### Maintenance
- remove duplicate pull_request_template.md


## [2.6.1] - 2026-08-18

### Added
- **helpers:** add external_id pre-flight lookup for memberships


## [2.6.0] - 2026-08-17

### Added
- **woo:** block emails per order and stop AutomateWoo workflows


## [2.5.7] - 2026-08-13

### Added
- **org-search-select:** auto-hide type field when only one org type


## [2.5.6] - 2026-08-13

### Fixed
- **helpers:** return errors from assign_person_to_org_membership


## [2.5.5] - 2026-08-11

### Added
- **support:** add shared CsvExporter with formula-injection prevention


## [2.5.4] - 2026-08-11

### Fixed
- **helpers:** log failures in wicket_update_membership_external_id


## [2.5.3] - 2026-08-06

### Added
- **orgss:** wire up auto_advance to advance GF page after org select


## [2.5.2] - 2026-08-05

### Fixed
- **banner:** show CTA callout without a link row


## [2.5.1] - 2026-08-04

### Fixed
- configurable card-featured image ratio, natural blurred-fill frame, Members Only tag seat


## [2.5.0] - 2026-08-04

### Added
- TEC touchpoints for admin and CSV attendee adds, removals and registration answers #minor


## [2.4.23] - 2026-08-04

### Fixed
- TEC touchpoint duplicate writes, venue-less events and null person_id


## [2.4.22] - 2026-07-30

### Fixed
- **service-identities:** send attributes as object not array


## [2.4.21] - 2026-07-30

### Added
- **helpers:** add slug-based service resolver
- **helpers:** generic service-identity CRUD + person wrappers


## [2.4.20] - 2026-07-30

### Other
- Clarifying what the demo link should be
- Update CONTRIBUTING.md
- Added Alex's suggestion to PR template
- Creating a pull request template and contributing guidelines for the project.


## [2.4.19] - 2026-07-27

### Added
- **helpers:** add service identity mint helper for MDP sequential generation

### Fixed
- **helpers:** address review on service identity helpers
- **helpers:** key active-memberships memoization by UUID


## [2.4.18] - 2026-07-27

### Fixed
- reset sidebar contextual nav body content per accordion item


## [2.4.17] - 2026-07-24

### Other
- Honor email_type and phone_type extras in wicket_create_or_get_person


## [2.4.16] - 2026-07-21

### Added
- **modal:** add dual-mode modal component, trigger, and get_modal_pair helper


## [2.4.15] - 2026-07-21

### Added
- **helpers:** defensive logs on org assign failure for QA observability
- **helpers:** add wicket_supports capability registry and overflow flag on org assign
- **memberships:** add copy_previous_assignments param to org assignment


## [2.4.14] - 2026-07-20

### Added
- add open-ended widget_config passthrough to profile components

### Fixed
- preserve empty-object shape in requiredResources round-trip
- emit widget_config before plugin-owned keys, not after
- guard widget_config value emit against json_encode() failure
- quote widget_config keys as JSON to prevent stored XSS

### Maintenance
- drop dead duplicate hiddenFields emit


## [2.4.13] - 2026-07-13

### Fixed
- scope role removal to org, handle already-absent roles, log delete errors

### Documentation
- add automated release process to AGENTS.md #norelease
- self-contained release automation reference #norelease
- add release automation reference #norelease


## [2.4.12] - 2026-07-09

### Added
- **ci:** generate CHANGELOG.md entry on release

