# Native image publication

The bounded publisher source admits the fixed Waterline **2.25.12** candidate.
Package/tag and image delivery remain separate: do not announce an image or advance the current
product tuple until the normal package and anonymous native acceptance succeed.
Source admission is not execution approval. Existing operator stops and each
separate build, inspection, retrieval, publication and observation gate still
apply; changing the fixed version does not resume a stopped task.

1. Qualify the exact source, merge it, and independently record its commit/tree.
   Review both workflow commits and SHA-256 fingerprints. Never move a tag.
2. The tag starts `service-image.yml`. Native amd64/arm64 runners build OCI
   archives, import and test those exact images, and upload immutable artifacts.
   These jobs have read-only permissions and no publication Environment, registry
   login or registry cache write. The unprivileged dispatcher can also qualify a
   candidate or rebuild an immutable release from reviewed main tooling.
3. Independently review the successful run/attempt, workflow identities and
   native artifact hashes. Dispatch `service-image-publish.yml` from the exact
   reviewed protected-main commit with those identities. Only a tag-push build
   or a reviewed main recovery build is admissible for promotion.
4. The protected publisher verifies the GitHub tag, source/tree, run and native
   archives before login. It rejects unsafe archive paths, links, changed blobs,
   wrong platforms, source/version labels and SDK provenance. It assembles the
   two verified image descriptors and their attestation manifests into one
   index, and uses [Skopeo's digest-preserving
   copy](https://github.com/containers/skopeo/blob/main/docs/skopeo-copy.1.md) to
   the fixed version. It never checks out candidate code, builds its Dockerfile,
   starts its image or executes candidate scripts. Existing different version
   digests and ambiguous registry reads are refusals.
5. The same job signs GitHub build provenance for the published index and both
   platform images with `actions/attest-build-provenance` and pushes it to the
   registry. Authentication is removed, then the existing installed-package and
   native image workflow runs on fresh unprivileged runners with anonymous pulls.
   Record the new index/children and actual acceptance before release promotion.

## Public provenance

Each native build exports BuildKit SLSA v1 provenance (`mode=max`) and an SPDX
SBOM as one attestation manifest per image. The verifier admits exactly one
image and one attestation manifest per archive. That manifest must reference
the image digest, hold exactly the two statements, stay within the size cap,
and record the reviewed `SOURCE_COMMIT` and `WATERLINE_VERSION` build arguments.
The published index therefore has four entries, and its digest covers all of
them. The SBOM generator is BuildKit's syft scanner, pinned by digest in
`service-image.yml`.

BuildKit leaves the `subject` list of each in-toto statement empty in an OCI
export. The binding to the image is the attestation manifest's `subject` and the
index's `vnd.docker.reference.digest` annotation, and the verifier requires
both. If a statement does name subjects, each one must be the image digest.

From 2.14.0, published acceptance fails unless the index carries one
attestation manifest per platform, and unless `gh attestation verify` accepts the
index and both platform digests. That check runs against both the GitHub API
and the registry copy, signed by this repository's publisher workflow on
`main`. Waterline 2.13.2 was published without public provenance.

## If publication fails after the push

A registry tag is immutable once pushed. The publisher still admits a rerun
with the same reviewed inputs when the tag already names the identical index.
The copy is then a no-op, and the attest steps sign again.
- **The attest step fails after the copy:** rerun the publisher with the same
  inputs. Never retag or overwrite.
- **The acceptance tooling fails before application/browser execution:** retain
  the failed run and repair the qualifier through ordinary source review and
  current-main checks. A separately selected fresh qualification may use that
  corrected runner with the same immutable image/source/publisher identities.
  Do not move a tag, republish different bytes, relax the guard or rerun an
  unchanged failed qualifier. For example, the hosted shared Node cache is
  outside the held-source ownership boundary; the native browser job removes group/other write permission from only the
  selected pinned Node path before capture. Each component must already be an
  owned non-symlink directory/file, retain its inode and owner, and pass the
  unchanged loader afterward. No executable bytes or unrelated tool paths change.
- **Application, browser behavior or installed-package acceptance fails:** do
  not announce the release or advance the product tuple. Record the failure on
  the release issue, then fix forward in the next patch version.
- **An image already exists under the tag with a different index:** the
  publisher refuses. Investigate before taking any other action.

The publication Environment admits only the protected-main publisher. Under the
[existing credential decision](https://github.com/durable-workflow/waterline/issues/241#issuecomment-6557110452),
normal publication uses the existing repository-level `DOCKERHUB_USERNAME` and
`DOCKERHUB_TOKEN` through the reviewed login step. Credential rotation or migration
is separate maintenance and is not a release prerequisite. Keep candidate builds
credential-free, verify the inert artifact handoff before login, and remove
publication authentication before anonymous acceptance.

The OCI layout and index follow the [OCI image layout](https://github.com/opencontainers/image-spec/blob/main/image-layout.md)
and [image index](https://github.com/opencontainers/image-spec/blob/main/image-index.md)
specifications. Archives and provenance are inert input to the publisher, not
commands. Missing, failed, expired, stale or mismatched evidence never qualifies.

## Installed-graph and route-cache qualification

The 2.25.12 source candidate pins the reviewed production lock. Before any
artifact can be accepted, collect the actual Composer installed-package metadata
inside a clean qualification filesystem and compare every production package's
name, version and source reference with the lock archived from the independently
reviewed source commit. Missing, extra, duplicate, development or Core packages
are refusals. An SDK-only check does not establish the complete installed graph.
Keep the standalone graph separate from an embedded host's own lock and cache.

The optional `--installed-json` input to `waterline_release_identity.py` compares
that metadata as inert JSON. It neither installs packages nor starts an image,
and existing workflows do not enable this optional check automatically. Its
receipt alone does not establish the origin of the metadata: the separately
reviewed collector must bind the actual source commit, lock digest, platform,
image config and OCI archive or published manifest to the package observation.

On each admitted native candidate architecture and each anonymous published
platform, qualification must begin with clean vendor/bootstrap-cache state,
verify the actual PHP and canonical Waterline class paths, then clear, build,
inspect and clear the route cache against the patched installed graph. Compare
stable route identities and exercise `/up` plus existing service API, request
budget and refusal/recovery controls before and after the rebuild. Retain the
cache and graph observations with the exact source/config/artifact subjects.
Neither the Dockerfile nor entrypoint currently prebuilds a route cache; this
qualification requirement does not change production cache policy. No compiled
cache or vendor tree from an older artifact can stand in for this proof.

Keep any additional graph/cache report separate from the publisher's existing
two-file native-artifact allowlist. The protected publisher must continue to
verify inert content without executing Composer, candidate helpers or images.
Fresh complete dependency audits, both full package inventories, current scan
databases and zero HIGH/CRITICAL findings remain separate acceptance conditions.
Frozen 2.15.0 source, tag, digests, aliases and observer/cohort records remain
historical inputs and supply no clearance for the new candidate.

## Service image security checks

Native image builds verify PHP's loaded libcurl, the curl executable and its
library against the patched curl floor, alongside the PHP, CA-store and Brotli
checks. The exact exported OCI archive is scanned with the pinned scanner and
a current vulnerability database before native HTTP and health qualification.

The compact scan summary is part of native provenance. Publication requires
that it matches the archive, image config and architecture, includes package
inventory, has no high or critical findings, and uses a database updated within
24 hours. Missing, failed or stale scan evidence refuses promotion.

The daily **Rescan published service image** workflow resolves both platform
digests from the immutable stable index in
[`release/service-image-security.json`](../release/service-image-security.json).
Update that index only after the replacement image has been published and
accepted. The workflow retains compact inventory and finding summaries.
Historical application smoke tests do not qualify an older image against the
new curl policy.
