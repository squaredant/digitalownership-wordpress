=== DigitalOwnership Publication Verification ===
Contributors: squaredant
Tags: provenance, publishing, verification, blockchain, content integrity
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create fixed, verifiable versions of selected posts and pages.

== Description ==

DigitalOwnership Publication Verification creates a private fixed JSON version of a selected WordPress post or page before it is released. An Editor submits that exact version for review, a WordPress Administrator approves or declines it, and the linked DigitalOwnership account holder approves the two registrations that spend credits. Only after both registrations complete does WordPress publish the exact approved version with its public verification link.

For a revision to an already public article, the existing registered version remains live while the replacement is reviewed. The author can choose earlier public versions to disclose and add an optional public revision note when submitting the replacement.

Use an organisation-owned publishing account, such as `publications@company.example`, for the linked DigitalOwnership account. The account holder reviews a version-specific rendered preview and exact JSON file before deciding whether to approve each registration; no credit is spent when an account review is declined.

The plugin does not upload your content to DigitalOwnership. It stores a site-local connection token in WordPress so approved registration requests can be made without placing a reusable DigitalOwnership credential in post metadata or browser code.

== External service and privacy ==

This plugin uses the DigitalOwnership service at https://digitalownership.squaredant.com/ only after a WordPress Administrator connects the site to a DigitalOwnership account, approves a submitted fixed version, and the DigitalOwnership account holder approves registration.

For an approved registration, the plugin sends DigitalOwnership the SHA-512 fingerprint of the fixed JSON file, its hash scope, blockchain registry details, and a request identifier. It does not send the post body, local image bytes, attachments, or other original file bytes for registration.

The plugin can publish a public evidence manifest for a completed version. That manifest contains the DigitalOwnership account registration email, the public fixed-content URL, its SHA-512 fingerprint, and public blockchain references. New manifests include the original chain ID, Registry address, and Account Key Directory address with the fixed-content entry so readers can check its registration directly on-chain. The email address is public by design because independent verifiers use it to derive the account-linked registration key. Use an organisation-owned publishing address instead of a personal email address, and do not use the plugin for content where this disclosure is unsuitable.

DigitalOwnership's [Terms of Service](https://digitalownership.squaredant.com/terms) and [Privacy Notice](https://digitalownership.squaredant.com/privacy) apply to the external service. The plugin also adds suggested text under **Settings > Privacy** in WordPress for site administrators to review and include in their own privacy policy.

== Installation ==

1. Upload the plugin ZIP through **Plugins > Add New > Upload Plugin**, then activate it. Alternatively, upload the extracted folder to `/wp-content/plugins/`.
2. As a WordPress Administrator, open **Settings > DigitalOwnership Verification** and select **Connect DigitalOwnership account**. Use the organisation-owned publishing account. DigitalOwnership opens in a new tab; after approving the connection there, return to the still-open WordPress Settings tab and select **Check account connection now**.
3. In the same settings, create and download a site authorization request. The account holder uploads it under **Add a WordPress, CLI, or pipeline device**, authorizes the site, and downloads the signed JSON. Upload that JSON in WordPress under **Activate site Pipeline device**.
4. The Author writes and saves the draft, then enables **Use a fixed, verifiable version of this publication and show its public verification link**. The Editor reviews the saved draft, selects **Fix saved content for review**, and submits it for administrator review.
5. The Administrator checks the fixed preview and SHA-512 and selects **Approve and request DigitalOwnership registration**.
6. The DigitalOwnership account holder reviews and approves the exact fixed-content file. When it is registered, the plugin prepares the separate evidence file for a second account approval.
7. After both approvals, return to WordPress and select **Refresh registration and publication status**. Open the public post and follow its verification link.

If a fixed-content or evidence-file account-review link expires or is declined before registration, a WordPress Administrator can request a new review. This creates a new review link for the unchanged file and its existing SHA-512; it does not repeat administrator approval or spend a credit.

Private fixed versions are not served publicly. The account-holder review uses an unguessable, version-specific review link for the rendered preview, exact JSON, and declared local images. The public fixed-content JSON, evidence file, image routes, and verification link become available only after registration completes and the version is released.

Activating, upgrading, saving, or changing a post status never removes or archives evidence automatically. Withdrawal remains a separate administrator-confirmed action.

= Editorial roles =

An Author may write, save, and revise a draft, but cannot create or submit a
fixed version. The plugin grants the
`digitalownership_manage_fixed_versions` capability to the standard Editor
and Administrator roles on activation and upgrade. A site owner can grant that
capability to a custom editorial role through its normal role-management
process. The user who creates a fixed version is the only Editor or
Administrator who can submit that exact version for administrator review.

An Administrator may discard an unsubmitted or declined private workflow. That
removes its private fixed files without spending a credit, after which ordinary
WordPress editing, trashing, or deletion can continue. A completed public
publication still requires the separate withdrawal process before deletion.

= Restoring a post or backup =

The plugin keeps its publication index in WordPress post metadata. If restoring a post revision or database backup removes that metadata but the matching final `content.json` and `manifest.json` still remain under the uploads directory, the plugin can rebuild the public index automatically. It does so only for a public post whose current saved body and local images reproduce the exact fixed JSON and whose manifest matches that JSON's SHA-512 fingerprint. It never recovers private review records or draft files. If a full restore also removed the generated files, restore them from the same backup or retain the downloaded fixed JSON and manifest as evidence.

An active verified publication must be withdrawn before it can be moved to Trash or permanently deleted. The separate administrator-only **Withdraw public verification** action requires confirmation before removing its public fixed-content and evidence files. Exact bytes are retained in a private WordPress archive that only administrators can download. Archived or withdrawn evidence cannot be selected or republished as a public historical version. Permanent deletion after withdrawal removes that archive too.

== Upgrade Notice ==

= 1.1.2 =
New publication manifests include the chain and contract addresses needed to verify the fixed-content registration directly on-chain.

= 1.1.1 =
Production connections automatically use the production verifier when the inherited setting points to staging.

= 1.1.0 =
* Adds account-approved fixed-content and evidence-file registrations, clearer editorial handoffs, and public verification for completed versions.

= 1.0.1 =
Clearly distinguishes a pending local connection request from a confirmed
DigitalOwnership account connection. Registration cannot proceed until the
account holder has confirmed the link.

= 1.0.0 =
First stable release. It replaces the 0.9.0 beta workflow; earlier fixed
versions cannot be migrated into this release.

== Frequently Asked Questions ==

= Does the plugin upload my post or page to DigitalOwnership? =

No. WordPress creates the fixed JSON file on your site. For registration, it
sends only that file's SHA-512 fingerprint, hash scope, blockchain target, and
request ID. The post body and local image bytes remain on your site.

= Who can approve a publication registration? =

An Editor prepares and submits a fixed version. A WordPress Administrator
approves or declines it. The linked DigitalOwnership account holder separately
approves the fixed-content and evidence-file registrations.

= What does visitor verification prove? =

It confirms that the public fixed-content file and evidence file match their
registered fingerprints, and that matching registrations existed no later than
their recorded blockchain times. It does not prove authorship, legal ownership,
or that the content is true.


= Why do readers not see my latest saved edit? =

For an already public publication, readers continue to see the last registered
fixed version while a replacement is reviewed and registered. The original
author selects **Start private revision**, saves the edits, creates a new
private fixed version, submits it for review, and completes both account
approvals to publish the replacement.


= When should I save my post or page? =

Save before creating a private fixed version: it always uses the last saved
title and content. Once a version is publicly verified, ordinary saves are
locked until the original author selects **Start private revision**. A changed
saved post requires a new fixed version and a new approval workflow.

= Can I style the evidence panel? =

Yes. In your theme's Additional CSS settings, add this rule to give the
evidence panel more space and a thin divider above it:

```
.dovp-verification {
  margin-top: 2.5rem;
  padding-top: 1.25rem;
  border-top: 1px solid #d0d0d0;
  margin-bottom: 2rem;
}
```

The rule applies to all DigitalOwnership evidence panels on your site.
It changes only the display. Your registered article and manifest keep their
original bytes.

= Can I turn off verification for a publication? =

Yes, but do so deliberately. A WordPress Administrator selects **Withdraw
public verification** and confirms the action. This removes the site-hosted
fixed files and verification link while retaining the exact bytes in the
administrator-only archive. It does not erase an existing blockchain
registration.


== Screenshots ==

1. An Editor creates a private fixed version of a saved post or page.
2. The editor submits the fixed version for administrator review.
3. A WordPress Administrator reviews the exact fixed version and SHA-512 fingerprint.
4. The DigitalOwnership account holder approves the fixed-content registration.
5. The DigitalOwnership account holder registers the fixed-content fingerprint on-chain.
6. The account holder reviews and approves the separate public evidence file.
7. The account holder reviews and  registers the public evidence file fingerprint on-chain.
8. Readers see the public verification link under the post or article.
9. Readers use the public verification link to independently check the published version.

== Changelog ==

= 1.1.2 =
* Include the chain ID, Registry address, and Account Key Directory address in new public evidence manifests.

= 1.1.1 =
* Resolve the saved staging verifier URL to the production verifier when the site uses the production service.

= 1.1.0 =
* Adds site Pipeline device authorization and separate account approvals for fixed content and the evidence manifest.
* Separates Author, Editor, Administrator, and account-holder review steps.
* Keeps the current public version verifiable while a private revision is reviewed.
* Shows registration status to Editors and keeps account-review controls in the Administrator view.

= 1.0.1 =
* Confirm the DigitalOwnership account link with the service before presenting it as connected.
* Explain how to complete or cancel an unfinished connection request in Settings.
* Prevent editorial submission or administrator registration approval while the account connection is not confirmed.

= 1.0.0 =
* First stable WordPress.org release, replacing the 0.9.0 beta workflow.
* Adds private fixed-version review, administrator approval, and separate account-holder approval for fixed content and its public evidence file before publication.
* Keeps the active public version visible while the original author prepares and registers a revision.
* Locks ordinary saves during review and registration; only the original author can save an explicitly opened private revision.
* Preserves public evidence through ordinary saves, status changes, activation, and upgrades; withdrawal is an explicit administrator-confirmed action.
* Prevents WordPress autosaves while a fixed version is under review or registration, and requires withdrawal before an active verified publication can be trashed.
* Restores valid public evidence metadata from matching final JSON and manifest files after a metadata-only recovery.
* Clarifies revision actions, requires a saved editor state before fixing or pausing a revision, and omits a publication date until WordPress has one.

= 0.9.0 =
* Add private fixed-version review before first publication.
* Require WordPress administrator approval before a DigitalOwnership registration request is created.
* Publish a new article only after the account holder approves both the fixed-content and evidence-file registrations.
* Keep the existing registered version live while a replacement is reviewed and registered.
* Remove the former Markdown, manual-manifest, and public-first workflows. Versions created by earlier pre-1.0 releases are not supported after this upgrade.

= 0.8.1 =
* Load standalone fixed-content and evidence-file preview styles through the WordPress stylesheet queue.

= 0.8.0 =
* Refresh the editor evidence panel from an authenticated WordPress status endpoint, independent of Gutenberg save-event timing.
* Add a clear completion state with reader-verification and evidence links.

= 0.7.5 =
* Detect the confirmed saved post timestamp in Gutenberg before refreshing the publication evidence panel.

= 0.7.4 =
* Refresh the publication evidence panel reliably after a successful manual Gutenberg save so changed content is flagged without a browser refresh.

= 0.7.3 =
* Document the activation-time evidence metadata cleanup query for Plugin Check.

= 0.7.2 =
* Document intentional public-route and administrator-only Plugin Check exceptions.

= 0.7.1 =
* Address WordPress Plugin Check filesystem, output escaping, and translation annotations.

= 0.7.0 =
* Relicense the plugin package as GPLv2 or later and include a license notice.

= 0.6.12 =
* Remove pre-release wording from the active documentation.

= 0.6.11 =
* Clarify that archived or withdrawn evidence remains administrator-only and cannot later be republished as public version history.

= 0.6.10 =
* Show the optional public revision note only when an earlier public registered version can be disclosed.

= 0.6.9 =
* Let writers choose earlier public registered versions and an optional public revision note before the public evidence file is reviewed.
* Show the selected version history and revision note to readers from the approved evidence file.

= 0.6.8 =
* Show an editor-only history of the fixed public versions, including timestamps and links to each fixed-content file and evidence manifest.

= 0.6.7 =
* Clarify that the per-publication checkbox enables public verification but does not start a registration.
* Show the first fixed-version action only after a public post has been enabled and saved.

= 0.6.6 =
* Show an explicit warning after a previously verified publication is made non-public and later republished.
* Refresh the publication-evidence box after an explicit Gutenberg save so changed-content warnings appear without a manual browser refresh.

= 0.6.5 =
* Retain unpublished fixed JSON and evidence files in a private administrator-only archive while removing public copies.
* Let new public manifests declare and independently verify which earlier registered version they replace.

= 0.6.4 =
* Remove stale local evidence for non-public publications when the plugin is activated or upgraded.

= 0.6.3 =
* Allow publication evidence only for publicly published, non-password-protected posts and pages.
* Remove local evidence files and disable their public routes when a publication is unpublished, made private, trashed, or deleted.

= 0.6.2 =
* Make the per-publication opt-in explicit: enabling a fixed version also enables its public verification link.

= 0.6.1 =
* Serve local images in newly created fixed versions through versioned publisher URLs that verify the recorded SHA-512 before returning bytes.
* Provide browser-verification CORS headers from the plugin route, without requiring web-server configuration for standard WordPress uploads.

= 0.6.0 =
* Prepare the public evidence-file review automatically after fixed-content registration.
* Use one consistent account-review layout for fixed content and public evidence files, including rendered previews and browser-side SHA-512 comparison.

= 0.5.9 =
* Separate writer review requests from account-holder approval or decline decisions.
* Use an immutable rendered preview of the fixed JSON file during account review.

= 0.5.8 =
* Let account holders read the fixed publication and compare its SHA-512 fingerprint before approving its registration.

= 0.5.7 =
* Hide obsolete approval and evidence controls when saved WordPress content has changed; prompt the editor to create a new fixed version instead.

= 0.5.6 =
* Clarify installation, account linking, saved-content snapshots, and the two registration approvals.

= 0.5.5 =
* Recommend an organisation-owned publishing account because its registration email is public in completed evidence manifests.

= 0.5.4 =
* Add WordPress privacy-policy suggested text and clear external-service disclosure.
* Prepare a lean review ZIP and documented Plugin Check workflow for WordPress.org submission.

= 0.5.3 =
* Add in-dashboard guidance for editorial, WordPress-administrator, and account-holder responsibilities.

= 0.5.2 =
* Clarify that a fixed version always captures the last saved WordPress content.

= 0.5.1 =
* Present fixed-content and public-evidence registration as two explicit steps.
* Keep the new-version action out of an active registration workflow.

= 0.5.0 =
* Record SHA-512 fingerprints for local WordPress upload images in new fixed JSON versions.
* Let visitors optionally check declared image bytes independently in their browser.

= 0.4.2 =
* Simplify the editor to one account-reviewed registration path and fixed JSON content.
* Simplify the editor interface for publication registration.

= 0.4.1 =
* Submit evidence actions through a dedicated WordPress admin form so they work reliably in the block editor.

= 0.4.0 =
* Generate a private manifest draft from a completed canonical registration.
* Require a separate account approval before publishing and registering the manifest.
* Publish the unchanged manifest bytes and enable verification automatically after completion.

= 0.3.4 =
* Make status refresh independent of the WordPress editor form.

= 0.3.3 =
* Submit evidence-box actions as protected POST requests through the WordPress editor form.

= 0.3.2 =
* Fix evidence-box registration actions inside the WordPress post editor.

= 0.3.1 =
* Fix a PHP parse error in the account-approval request workflow.

= 0.3.0 =
* Add linked-account canonical-file registration from the WordPress evidence box.
* Offer an explicit immediate-registration option and a stricter account-owner approval option.
* Keep manifest generation and its separate registration manual at this stage.

= 0.2.1 =
* Send account-link requests to the independent DigitalOwnership account page instead of falling back to the WordPress dashboard.

= 0.2.0 =
* Add a revocable DigitalOwnership account-connection flow for this WordPress installation. Registration from the WordPress editor is planned for a later pre-1.0 update.

= 0.1.9 =
* Add release-package checks and clarify whether a canonical version is awaiting registration or has an attached manifest.

= 0.1.8 =
* Preserve the exact uploaded manifest bytes so an exact-file registration remains verifiable after attachment.

= 0.1.7 =
* Fix canonical JSON, Markdown, and page metadata output to use real line breaks rather than literal backslash-n characters.

= 0.1.6 =
* Add an administrator-only diagnostic query mode for integration troubleshooting.

= 0.1.5 =
* Resolve the canonical publication from the singular page query rather than a mutable content-filter context.

= 0.1.4 =
* Render active canonical content independently of theme loop and query-state checks.

= 0.1.3 =
* Serve canonical artifact URLs directly without a WordPress trailing-slash redirect.

= 0.1.2 =
* Render the canonical body and visible verification panel after other content filters.

= 0.1.1 =
* Fix public artifact lookup for canonical versions generated by the initial implementation.

= 0.1.0 =
* Initial implementation: versioned JSON and Markdown canonical artifacts, manifest attachment, CORS-enabled artifact delivery, visible verification links, and provenance discovery metadata.
