# Release process

The `Version` header in `ts-search-suggest.php` is the only source of the version. The first `CHANGELOG.md` entry must match it. Nothing is stamped from a tag.

## Prepare

1. In a reviewed pull request, set the version, date the changelog entry and write its upgrade notes and supported versions.
2. Merge to the default branch. Merging never tags, releases or publishes.
3. Check out the merged commit with a clean tree and run the preflight. It needs Docker, PHP with `zip`, Node, `jq` and an authenticated `gh`.

```bash
bin/preflight.sh vX.Y.Z
```

## Release

Only when someone asks for the release. On GitHub, open **Actions**, choose **Release** and press **Run workflow** on the default branch. There is no version to type: it comes from the plugin header, and the run stops if that version was already released from another commit.

Pushing the tag by hand does the same:

```bash
git tag -a vX.Y.Z -m vX.Y.Z <commit>
```

```bash
git push origin vX.Y.Z
```

Never move, delete or reuse a tag.

## What the workflow does

It checks the metadata, builds the ZIP once and verifies it. The button then creates the tag. Either way the tag's identity and default-branch containment are checked, and the run leaves an unpublished draft holding only `ts-search-suggest-X.Y.Z.zip`. It downloads the asset again and compares the bytes. The digest and manifest are printed in the job log.

Publishing the draft is a manual decision, and so is any Store distribution. Neither rebuilds the ZIP.

## Rerun and recovery

- A passing failure, such as a network error: rerun the same workflow run. An empty draft is filled; a matching asset is left as it is.
- An upload cut off partway can leave a broken asset on the draft. The run stops; delete that asset from the unpublished draft and rerun.
- A draft with different bytes, an extra asset, or an already published release: the run stops. Keep the evidence and find out why before changing anything by hand.
- A fault in the source or the metadata: the version is used up. Fix it through a pull request and release the next patch number.

## Rollback

Install the previous ZIP over the new one. Settings are kept.

```bash
wp plugin install /path/to/ts-search-suggest-PREVIOUS.zip --force
```

If that version was never released, rebuild its ZIP from its commit:

```bash
git archive --format=zip --prefix=ts-search-suggest/ -o ts-search-suggest-PREVIOUS.zip COMMIT
```

Then purge the page cache and the plugin's asset URLs.

## Local build and checks

```bash
npm ci
```

```bash
php bin/build-zip.php
```

```bash
php bin/verify-zip.php dist/ts-search-suggest-X.Y.Z.zip
```

```bash
for t in tests/release/*.test.sh; do bash "$t"; done
```

```bash
bin/rehearse-upgrade.sh dist/ts-search-suggest-X.Y.Z.zip
```

## Not tested until the first real tag

The workflow's tag trigger, the event values GitHub sends, the job token's right to create drafts and upload, and `--generate-notes`. The scripts it calls are tested locally; the release script against a fake `gh`.
