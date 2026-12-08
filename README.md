# DigitalOwnership Publication Verification for WordPress

Publish a fixed, publicly verifiable version of a WordPress post or page. The team reviews the exact version before publication, and readers can check it from the verification link on the article.

```mermaid
flowchart LR
    A[Author saves draft] --> E[Editor fixes and submits saved content]
    E --> W[Administrator reviews fixed version]
    W -->|Approve| F[Account holder approves fixed content]
    W -->|Decline| A
    F --> M[Account holder approves evidence file]
    M --> P[WordPress publishes verified version]
    P --> V[Reader verifies publication]
```

## 1. Set up the account and install the plugin

1. Sign in to an organisation-owned DigitalOwnership account. Complete business onboarding and activate its first browser **Approval** device. Keep the encrypted backup and its passphrase separately.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the plugin release ZIP, and activate it.
3. As a WordPress Administrator, go to **Settings → DigitalOwnership Verification** and select **Connect DigitalOwnership account**. Approve the connection in the DigitalOwnership tab. Return to WordPress and select **Check account connection now**.

If this site was connected to staging, check its service and verifier settings
and reconnect it to production. See [Move a staging connection to production](docs/publisher-manual.md#move-a-staging-connection-to-production).

Use a publishing address such as `publications@example.org`. The account email appears in public evidence so readers can verify registrations.

## 2. Authorize this site to prepare registrations

```mermaid
sequenceDiagram
    participant W as WordPress Administrator
    participant A as DigitalOwnership account holder
    W->>W: Create site authorization request
    W->>A: Send downloaded request JSON
    A->>A: Check site device address and approve
    A->>W: Return signed JSON
    W->>W: Upload JSON and activate site device
```

1. In WordPress settings, select **Create site authorization request**, then **Download site authorization request**. If prompted, select the active Approval device the account holder will use.
2. In the DigitalOwnership account, unlock that Approval device and open **Add a WordPress, CLI, or pipeline device**. Upload the request. Compare the proposed **Pipeline** role and address with WordPress, authorize, and download the signed JSON.
3. Back in WordPress settings, upload the signed JSON under **Activate site Pipeline device**. Confirm WordPress reports the installation is authorized.

The site uses its own Pipeline device to prepare registration requests. The account holder signs each exact registration from their Approval device.

## 3. Review and publish a version

| Who | What to do |
| --- | --- |
| **Author** | Write and save the draft. In **DigitalOwnership publication evidence**, select **Use a fixed, verifiable version of this publication and show its public verification link**. Save and hand the draft to an Editor. |
| **Editor** | Review and save any edits. Choose **Fix saved content for review**, inspect the fixed version, then submit it for administrator review. |
| **Administrator** | Open the fixed preview and check its SHA-512. Select **Approve and request DigitalOwnership registration** to open the account review for the fixed file. |
| **Account holder** | Open the fixed-content review. Read the preview, compare the SHA-512 of the exact JSON, unlock the Approval device, and approve. |
| **Account holder** | Open the evidence-file review once fixed-content registration completes. Review the evidence and its SHA-512 and approve it. |
| **Administrator** | Return to WordPress and select **Refresh registration and publication status** to retrieve the completed result and confirm the post is public. |

Each newly registered file uses one registration from the account’s available allowance. The **fixed-content JSON** preserves the version readers should see. The **evidence manifest** points to that exact file and its confirmed registration. Both are registered so readers can check the publication and the evidence that links to it.

```mermaid
flowchart LR
    C[Fixed content JSON] --> R[Register fixed content]
    R --> M[Build evidence manifest with hash and receipt]
    M --> S[Register evidence manifest]
    S --> P[Publish article and verification link]
```

## 4. Verify what readers see

Open the published post in a signed-out browser and follow its verification link. Confirm that the verifier finds both registrations and that the fixed content matches the version you approved. In WordPress, **Verify live version** opens the same verification flow.

For an update, the Author selects **Start private revision**, saves the changes, and submits the revision to the Editor. The current verified article stays live during review. Follow the same approvals for the replacement.

```mermaid
flowchart LR
    A[Current version stays public] --> B[Author submits private revision]
    B --> C[Editor fixes revision]
    C --> D[Administrator and account holder review]
    D -->|Approved and registered| E[New version becomes public]
    D -->|Declined| B
```

See the [publisher manual](docs/publisher-manual.md) for revisions, withdrawal, storage, privacy, and troubleshooting. See the [WordPress plugin readme](readme.txt) for release and installation information.
