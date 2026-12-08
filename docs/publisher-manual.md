# DigitalOwnership Publication Verification for WordPress

[Back to the WordPress quick start](../README.md)

This guide covers DigitalOwnership Publication Verification 1.1. Run a
test publication with your organisation account before using the workflow
for live editorial work.

This WordPress plugin is the first publishing integration for the
DigitalOwnership web-publication verification protocol.

## License

The plugin code is licensed under the GNU General Public License, version 2 or
later (GPLv2-or-later). See [LICENSE](../LICENSE). The DigitalOwnership name and
SquaredAnt branding are not granted as trademark rights by that software
license.

## Privacy And External Service

DigitalOwnership is an external service. The plugin contacts it only after a
WordPress Administrator connects the site to a DigitalOwnership account, or an
Editor explicitly requests a registration that the account holder approves.

For an approved registration, WordPress sends the SHA-512 fingerprint of the
fixed JSON file, its hash scope, blockchain registry details, and a request
identifier. It does not send the publication body, local image bytes,
attachments, or other original file bytes for registration.

The public evidence manifest intentionally contains the linked account's
registration email, fixed-content URL, SHA-512 fingerprint, and public
blockchain references. The email is public because independent verification
uses it to derive the account-linked registry key. Do not enable publication
verification where that disclosure is unsuitable.

Review the [DigitalOwnership Terms of Service](https://digitalownership.squaredant.com/terms)
and [Privacy Notice](https://digitalownership.squaredant.com/privacy). The
plugin also adds suggested text at **Settings > Privacy** in WordPress; each
site owner must review and include it in its own privacy policy where
appropriate.

The plugin keeps version records in WordPress post metadata, generated files
under `wp-content/uploads/digitalownership-publications/`, and the site-local
connection token in the WordPress options table. They remain until a site
administrator removes the relevant metadata and generated files. Removing the
token prevents future service requests but cannot retract public evidence that
has already been published.

Activating, upgrading, saving, or changing a post status never removes or
archives evidence automatically. Withdrawal remains a separate
administrator-confirmed action.

## Connect A DigitalOwnership Account

The plugin can link this WordPress installation to a DigitalOwnership account.
In WordPress, open **Settings > DigitalOwnership Verification** and select
**Connect DigitalOwnership account**. Sign in and approve the connection at
DigitalOwnership. The account page receives only a SHA-256 hash of a new
site-local token; the raw token is never placed in the browser URL.

Creating the local token does not complete the connection. The connection opens
DigitalOwnership in a new tab. The WordPress Settings tab refreshes
automatically to show **Check account connection now**. After approving the
connection there, return to WordPress and select that button; the plugin
confirms the linked account before it permits editorial review or registration.
The button is also shown immediately as a fallback if the browser prevents the
automatic refresh.
If you leave the account page without approving, use the clearly marked option
to complete or cancel the pending connection request.

Use an organisation-owned publishing account, such as
`publications@company.example`, rather than an individual's account. Its
registration email is written into each completed public evidence manifest so
that visitors can independently derive the account-linked registration key.
Treat that email address as public for every version this site publishes.

The site token is stored in the WordPress options table and can be removed in
WordPress or revoked from the linked devices list in the DigitalOwnership
account. Restrict WordPress administrator access accordingly.

## Move a staging connection to production

The plugin defaults to the production DigitalOwnership service. If the site
previously used staging, review the following overrides in `wp-config.php`.

| Constant | Production value |
| --- | --- |
| `DOVP_CREDIT_SERVICE_URL` | `https://digitalownership.squaredant.com/api/credit/api/plugin` |
| `DOVP_ACCOUNT_URL` | `https://digitalownership.squaredant.com/account` |
| `DOVP_VERIFIER_URL` | `https://digitalownership.squaredant.com/verify-publication` |

Remove staging overrides to use the defaults. In version 1.1.1, an old
staging verifier URL saved in WordPress settings resolves to the production
verifier automatically when the site uses the production API. A verifier
URL explicitly set in `wp-config.php` still takes precedence.

Reconnect WordPress using the production organisation account and authorize
its site Pipeline device on production. The production API supplies the
active Registry and Directory. A staging authorization applies only to
the staging Directory. Check that the site device is active before sending
a publication for account approval.

## How Approval-device authorization activates a site device

An **Approval device** is the account holder's signing key. Its private key
stays in the browser, CLI key file, or other protected local storage chosen by
the account holder. A WordPress installation has its own separate private key;
it never receives the Approval private key.

Before WordPress can register publication evidence, it creates a **Pipeline
device-addition request**. That request contains the linked account claim, the
site's new public device address, the requested `Pipeline` role, an expiry, and
a signature from the new site key proving that WordPress controls that key. The
account holder reviews those public details with an active Approval device and
signs approval of that exact request. The resulting JSON file contains public
request data and signatures — never either private key.

```mermaid
sequenceDiagram
    participant WP as WordPress site<br/>new Pipeline key
    participant Holder as Account holder<br/>Approval device
    participant Relay as DigitalOwnership service
    participant Directory as V2 Account Key Directory

    WP->>WP: Generate site key locally
    WP->>Holder: Download device-addition request<br/>(public address, role, expiry, site signature)
    Holder->>Holder: Check account, address, role and expiry
    Holder->>WP: Return Approval-signed JSON
    WP->>Relay: Submit both signatures
    Relay->>Directory: Relay add-device transaction
    Directory->>Directory: Recover Approval signer and require active Approval role
    Directory-->>WP: Site address is active as Pipeline
```

The contract accepts the addition only when the recovered Approval signer is an
active `Approval` device for the same account claim, the request has not
expired, and the new site key signed the matching request. A copied or altered
JSON file therefore cannot activate a different key, role, account, or expiry.

### What the two signatures prove

A cryptographic signature is a short `0x…` value made with a private key. It
is not a password, a handwritten signature, or encrypted content. It proves
that the holder of a particular private key approved one exact digital message
without revealing that private key.

- The new WordPress key signs: “I control this proposed public address and ask
  for this role on this account.”
- The Approval key signs: “I authorize that exact address, role, account, and
  expiry.”

The V2 contract recreates the message from those public fields and uses the
signature's built-in recovery information to derive the signer's public
Ethereum address. It then requires the recovered Approval address to be an
active Approval device for the same account, and the recovered WordPress
address to equal the proposed new site address. Change even one request field
and the signature no longer matches, so the contract rejects it.

Activation is a one-time key-lifecycle action; it does **not** register a file
and does not spend a registration credit. It does create a blockchain
key-lifecycle transaction. To replace a site device, authorize a new device
and revoke the old one; roles are not changed in place.

After activation, the roles differ:

```mermaid
flowchart LR
    A[Active Approval device]
    A -->|authorizes once| P[WordPress Pipeline device]
    P -->|signs each exact fixed file| R[Registration request]
    A -->|approves the same request| S[Approval signature]
    R --> T[V2 registry]
    S --> T

    A -->|authorizes once| D[Delegated device]
    D -->|registers exact files without<br/>per-file Approval signature| T
```

A `Pipeline` device cannot register a file by itself: every registration needs
the distinct Approval-device signature over the same file commitment, nonce,
and expiry. A `Delegated` device is a deliberate alternative for narrowly
controlled unattended automation; after its one-time authorization, it can
register without a per-file approval. WordPress uses the safer Pipeline path.

For the command-level device lifecycle guide, see the public
[V2 device-signing documentation](../../digitalownership-cli/docs/v2-device-signing.md).

## Roles And Approval Separation

The intended newsroom or publishing workflow does not require reporters to
have a DigitalOwnership account or a pipeline credential:

- The original WordPress **author** writes and saves the publication, then
  starts the DigitalOwnership workflow. For an already verified publication,
  that author explicitly starts a private revision, saves the changes, adds an
  optional proposed revision note, and selects **Submit revision to Editor**.
- A WordPress **Editor** reviews that submitted draft, creates the private
  fixed version, may refine the public revision note, and submits the exact
  version for administrator review.
- A WordPress **Administrator** connects or removes the site-level
  DigitalOwnership device token, then approves or declines the editor's
  proposed version.
- The DigitalOwnership **account holder** reviews the administrator-approved
  fixed content and fingerprint, then approves or declines each registration
  request.

Keep the organisation-owned DigitalOwnership account access and pipeline
credentials with the responsible senior publisher or administrator. An Editor
cannot approve a registration merely by creating its fixed version.

Once the workflow is enabled, WordPress keeps a new publication non-public
until both registrations complete. An Administrator may discard an unsubmitted
or declined workflow; that removes its private fixed files without spending a
credit, after which WordPress can manage the draft normally. Administrators can
also discard an older unregistered or declined candidate after a replacement
has been made. A completed public
publication still requires the separate withdrawal process before deletion.

The account holder does not need WordPress editing access: they review and
decide through DigitalOwnership. The review page shows a rendered view of the
version-specific fixed JSON file, rather than the mutable current WordPress
post. A person with unrestricted WordPress or server access remains an
operational trust boundary and should be controlled separately.

If the account holder declines or does not complete a fixed-content or
evidence-file review before its link expires, a WordPress Administrator can
request a new review. It issues a new review link for the same file and
SHA-512 without repeating administrator approval or spending a credit.

## Workflow At A Glance

```mermaid
flowchart LR
    A[Author\nwrite and save private revision] --> S[Author\nsubmit revision\nto Editor]
    S --> E[Editor\ncreate fixed JSON\nand submit review]
    E --> W[Administrator\napprove or decline\nexact SHA-512]
    W -->|approved| F[Account holder\napprove fixed-content\nregistration]
    F --> M[WordPress creates\nevidence manifest]
    M --> H[Account holder\napprove manifest\nregistration]
    H --> P[WordPress publishes\nexact approved version]
    W -->|declined| A
```

## Why Two Files Are Registered

```mermaid
flowchart LR
    C[Fixed content JSON\nexact article text and declared assets] --> R1[V2 registration 1]
    R1 --> M[Evidence manifest\ncontent URL, SHA-512, registration\nreferences, and publication history]
    M --> R2[V2 registration 2]
    R2 --> P[Public article and\nverification link]
```

The fixed-content JSON proves the exact editorial version. The evidence
manifest makes the separate public claim that this exact version is the version
published at the declared URLs and records the references visitors need to
verify it. The manifest is prepared privately during review; its public links
become active only after its own registration completes and WordPress releases
the version.

The plugin uses a staged path. An Author first hands the saved private revision
to an Editor. The Editor creates and submits the resulting fixed version to a
WordPress administrator. After the administrator approves it, the linked
DigitalOwnership account holder reads that immutable version, checks its
SHA-512 in DigitalOwnership, then approves or declines before a credit is
spent. The Editor can select earlier public versions for disclosure and add an
optional public revision note before administrator review. The plugin stores only
public-ledger evidence in WordPress post metadata.

After the fixed-version registration completes, WordPress builds the evidence
file from the completed public-ledger evidence and unchanged fixed content. It
obtains the linked account email only to place it in the manifest, where it is
public by design and needed by visitors to derive the account-linked registry
key. The account page opens the evidence-file review with a rendered preview
and its distinct SHA-512 fingerprint. Once that registration completes,
WordPress publishes the exact administrator-approved version and enables the
visitor-verification link.

## Release Package

Create the installable plugin ZIP from this directory:

```sh
node tools/check-release.mjs
node tools/build-release.mjs
```

This creates `dist/digitalownership-publication-verification-<version>.zip`.
Upload that ZIP through **Plugins > Add New > Upload Plugin**, or extract its
single plugin folder into `wp-content/plugins/`. The generated `dist/` folder
is not committed to Git.

For WordPress.org release packaging, SVN publication, and the official Plugin
Check scan, follow [the WordPress.org release guide](wordpress-org-release.md). The
Plugin Check helper requires a local WordPress installation and WP-CLI:

```sh
WP_PATH=/absolute/path/to/wordpress ./tools/plugin-check.sh
```

## Scope Of This First Version

- Supports WordPress posts and pages.
- Generates JSON fixed-content files.
- Keeps each generated version under WordPress uploads; it does not overwrite
  an earlier fixed-content file.
- Serves public artifacts from versioned WordPress URLs with CORS access for
  `https://digitalownership.squaredant.com`.
- Renders the selected post/page body from its active fixed version.
- Records SHA-512 fingerprints for local WordPress upload images used by new
  fixed versions. Visitors can optionally check those image bytes directly in
  their own browser.
- Generates a `digitalownership-publication-manifest-v1` manifest from a
  completed fixed-version registration and preserves its exact registered bytes.
- Adds a human-visible **Verify this version** link, `rel="provenance"` and
  `rel="alternate"` discovery links, plus matching Schema.org JSON-LD.

The plugin verifies the selected post or page body and declared local-image
evidence. It does not verify the wider theme, third-party embeds, remote media,
authorship, or legal ownership.

## Installation

1. In WordPress, open **Plugins > Add New > Upload Plugin** and upload the
   release ZIP. Alternatively, copy the extracted
   `digitalownership-publication-verification` folder into `wp-content/plugins/`.
2. Activate **DigitalOwnership Publication Verification** from the Plugins
   screen. Activation configures the publication artifact URLs automatically.
3. As a WordPress Administrator, open **Settings > DigitalOwnership
   Verification** and select **Connect DigitalOwnership account**. Sign in with
   the organisation-owned publishing account and approve the connection.
4. Edit a post or page and save it. In the **DigitalOwnership publication
   evidence** box, enable verification and select **Fix saved content for
   version of saved content**. Submit that exact version for administrator
   approval. An administrator approves or declines it; the linked account
   holder then approves the two registration requests before WordPress
   publishes it.

Creating a fixed version uses the last saved WordPress content. Unsaved block
editor changes are not included. Once a version is publicly verified, ordinary
saves are locked. The original author must select **Start private revision**;
readers continue to see the registered version while the replacement is edited,
reviewed, and registered.

The generated public artifact URL has this form:

```text
https://publisher.example/digitalownership-publication/42/2026-10-22t120000z/content.json
```

The files themselves are retained under:

```text
wp-content/uploads/digitalownership-publications/<post-id>/<version>/
```

Do not edit a generated artifact in place. Create and register a new version
when the publication changes.

### Restoring A Post Or Backup

The plugin keeps its publication index in WordPress post metadata. If a post
revision or database backup removes that metadata but the matching final
`content.json` and `manifest.json` still remain in the uploads directory, the
plugin can rebuild the public index automatically. It does so only for a public
post whose current saved body and local images reproduce the exact fixed JSON,
and whose manifest matches that JSON's SHA-512 fingerprint. It never recovers
private review records or draft files. If a full restore also removed the
generated files, restore them from the same backup or retain the downloaded
fixed JSON and manifest as evidence.

## Publication Visibility And Removal

Drafts, pending posts, private posts, and existing public posts can create a
private fixed version. A private candidate is not publicly readable. It becomes
public only after a WordPress administrator has approved it and the linked
DigitalOwnership account holder has approved both registration requests.
Password-protected posts are not supported.

An active verified publication must be withdrawn before it can be moved to
Trash or permanently deleted. The separate administrator-only **Withdraw public
verification** action requires a confirmation before removing the site-hosted
fixed-content and evidence files and making their former URLs return `404`. The
exact JSON and manifest bytes remain in a private WordPress post-metadata
archive that only administrators can download. Permanent deletion after
withdrawal also deletes the private archive.

Removal cannot retract a file that a third party already downloaded, a copy
held by an intermediary cache, or the public-ledger fingerprint created for an
already approved registration. The ledger contains a fingerprint, not the
publication body or image bytes. A later public version can declare that it
replaces an earlier registered version without republishing the earlier text.

## Register A Version

An Editor creates a private fixed version and uses **Submit exact version for
administrator review**. A WordPress administrator reads the rendered private
version and its SHA-512, then approves or declines the request. Approval opens
the first DigitalOwnership account review. The account holder separately reads
the immutable fixed-publication preview, checks the exact SHA-512 fingerprint,
and either approves or declines. WordPress provides the readable preview and
the SHA-512 before opening the DigitalOwnership approval page. That page can
independently download the fixed JSON file in the approver's browser and
compare its SHA-512 with the approval request. A decline spends no credit; the
Author can revise the draft and an Editor can submit a new private fixed
version. WordPress retrieves
the public-ledger result automatically. Each workflow action returns to the
editor with its updated state. Reload the
editor after an account-review action completed in another browser tab or
device.

After the fixed-version status is **completed**, WordPress creates the evidence
file from the exact fixed-content file and completed registration evidence. The
account page advances to its second review, where the account owner reads the
rendered evidence file and independently checks its fingerprint. When that
registration is completed, the plugin publishes the exact approved bytes at the
versioned manifest URL and activates the visible verification link.

The WordPress server does not need a CLI credential, API key, or wallet private
key. It uses the administrator-approved site connection and each registration
still needs the linked account holder's separate approval. The fixed-content
file and the public evidence file are distinct evidence objects; each consumes
one registration credit when newly registered.

## CORS And Image Checks

The plugin automatically adds the required CORS permission to its generated
fixed-content, public-evidence, and versioned local-image URLs. Basic and
local-image verification work without further Nginx, Apache, or CDN changes
for standard WordPress uploads.

## Publish An Update Safely

A fixed version is a historical snapshot. Never overwrite it or replace
its attached manifest. When the WordPress content changes:

1. The original author selects **Start private revision**, then edits and saves
   the post or page. Readers continue to see the last registered version.
2. The author selects **Submit revision to Editor**, optionally proposing a
   public revision note.
3. An Editor creates the exact fixed version, may refine the note, and submits
   it to an Administrator. A decline can include feedback visible to both the
   Author and Editor; the Author then revises and submits again.
4. After Administrator approval, the account holder separately approves the
   fixed file and evidence manifest. Reload the editor after external account
   approval; the verification link appears only after both registrations complete.

Earlier versioned artifact and manifest URLs remain available as historical
evidence. The visible post/page always renders the current fixed version.
When the saved post has changed, the editor hides incomplete or expired actions
for the older version and shows only the action to create a new fixed version.

The Editor decides which additional earlier public registered versions to
disclose and may refine the Author's proposed revision note. The immediate
predecessor is recorded once as `supersedes`; additional selected historical
versions are written as `previousVersions` in the new evidence file before the
account holder reviews its SHA-512 fingerprint.
Readers can then open or independently verify those selected historical
versions from the public evidence panel. Private or withdrawn versions remain
administrator-only archive material and cannot be republished through this
history feature.

## What Readers And Machines Receive

For an attached manifest, the public page includes:

```html
<link rel="alternate" type="application/json" href="...content.json">
<link rel="provenance" type="application/json" href="...manifest.json">
<link rel="alternate" type="application/vnd.digitalownership.manifest+json" href="...manifest.json">
```

`rel="provenance"` is a DigitalOwnership discovery convention, not a browser,
search-engine, or LLM quality guarantee. The plugin also emits Schema.org
metadata that describes visible publication data and links to the fixed-content
artifact and independent verification page. It does not assert that content is
true, authoritative, or high quality.

Readers select **Verify this version**. Their browser opens the independent
DigitalOwnership verifier, downloads the fixed-content file and manifest from
the publisher, and checks the published fingerprint against the public ledger.

## Content Contract

Only the post or page body is verified. The WordPress theme, navigation,
comments, cookie banner, advertisements, and other dynamic layout elements are
outside the verified area. This is intentional: registering a whole modern HTML
response is brittle and can make unchanged publication text fail verification.

Once enabled, the page body is served from the selected fixed version.
If the WordPress post is edited later, the editor sees a warning until a new
fixed version is created and registered. This prevents a changed draft
from silently replacing the verified version.

### Local Image Evidence

For each local WordPress image, the fixed version records its SHA-512
fingerprint and replaces the displayed image URL with a version-specific
verification route. The image is not copied. When a reader opens the page,
that route checks the current upload before serving it and refuses to display
it if its bytes have changed. The fixed version also removes responsive-image
attributes (`srcset` and `sizes`) so the browser cannot silently choose a
different image variant.

At the independent verifier, a reader can select **Also check declared local
images in this browser**. The reader's browser downloads each declared image
from the publisher's versioned plugin URL and hashes it locally;
DigitalOwnership does not receive, proxy, or store the image bytes. Before
returning an image, WordPress rechecks it against the SHA-512 fingerprint in
that fixed version. If the original upload was changed, replaced, or deleted,
the versioned URL refuses to return it. The verifier limits this optional check
to 25 images and 50 MB in total.

A successful fixed-content verification without the image option does not
verify image bytes. Remote images, video players, iframes, CSS backgrounds,
and third-party embeds are not image evidence in this release. Older fixed
versions retain their original registered image URLs; create a new fixed
version to use versioned image URLs after installing this release.

## Site Administrator Validation Checklist

This checklist is for the person installing or maintaining the plugin, not for
ordinary readers or editorial users publishing a normal version.

1. Create a private JSON version for a test draft page, then submit it for
   administrator review.
2. As an administrator, confirm the rendered private preview and SHA-512 match
   the intended saved post before approving it.
3. Confirm the artifact URL and any versioned local-image URL return
   `Access-Control-Allow-Origin: https://digitalownership.squaredant.com`.
4. As the linked account holder, approve the fixed-version registration in
   DigitalOwnership.
5. Approve the automatically prepared, separately rendered evidence-file
   registration in DigitalOwnership.
6. Confirm the visible verification link opens
   `https://digitalownership.squaredant.com/verify-publication` with the
   manifest URL parameter.
7. Edit the WordPress page and confirm the warning appears while the public
   page still renders the previously registered fixed content.

## Release Checks

`node tools/check-release.mjs` performs source-level checks before packaging:

- plugin header, runtime constant, and WordPress stable-tag versions match;
- public artifacts are served with the required scoped CORS header;
- local WordPress-upload images use versioned, SHA-512-checked publisher URLs
  and fixed versions do not retain responsive-image selection markup;
- uploaded manifests are stored as their original bytes, not reformatted JSON;
- the public verification link uses the independent verifier and carries the
  manifest URL.

These checks do not replace testing on a real WordPress installation. Run the
test checklist above for each supported WordPress/theme combination.

## Security Notes

- Do not put `DIGITALOWNERSHIP_PIPELINE_CREDENTIAL` or a five-minute access
  token in WordPress options, post metadata, JavaScript, or the database.
- The manifest and fixed-content file are public by design. Do not use this
  plugin for confidential pages.
- Do not bypass the independent verifier with a publisher-hosted green badge.
