'use strict';

// Prepared records have already passed release.php check. Proof-only follow-up
// commits are eligible; a tag alone is not evidence of completed publication.
function releaseAction({ pending, prepared, sha, tag = null, release = null }) {
    if (!Number.isSafeInteger(pending) || pending < 0) throw new Error('Invalid pending changeset count.');
    if (pending > 0) return 'prepare';
    if (prepared === null) return 'none';
    if (typeof prepared.version !== 'string' || !prepared.version || typeof prepared.notes !== 'string' || typeof sha !== 'string' || !sha) {
        throw new Error('Invalid prepared release decision input.');
    }
    if (tag !== null && (tag.type !== 'commit' || typeof tag.sha !== 'string' || !tag.sha)) {
        throw new Error('Release tag must directly reference a commit.');
    }
    if (release !== null) {
        if (tag === null || release.tag_name !== 'v'+prepared.version || release.target_commitish !== tag.sha ||
            release.draft !== false || release.prerelease !== prepared.version.includes('-') ||
            release.name !== 'Elide '+prepared.version || release.body !== prepared.notes) {
            throw new Error('Existing release metadata or tag disagrees.');
        }
        return 'none';
    }
    if (tag !== null && tag.sha !== sha) throw new Error('Unpublished tag points elsewhere.');
    return 'publish';
}

module.exports = { releaseAction };
