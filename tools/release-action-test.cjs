'use strict';
const assert = require('node:assert/strict');
const { releaseAction } = require('./release-action.cjs');
const prepared = { version: '0.1.0-alpha.3', notes: 'Release notes' };
const base = { pending: 0, prepared, sha: 'current' };
const tag = { type: 'commit', sha: 'current' };
const release = { tag_name: 'v'+prepared.version, target_commitish: 'current', draft: false,
    prerelease: true, name: 'Elide '+prepared.version, body: prepared.notes };
assert.equal(releaseAction({ ...base, pending: 1, tag: {type:'tag'}, release: {} }), 'prepare');
assert.equal(releaseAction({ ...base, prepared: null }), 'none');
assert.equal(releaseAction(base), 'publish'); // Proof-only follow-up, no tag yet.
assert.equal(releaseAction({ ...base, tag }), 'publish'); // Recover tag-only publication.
assert.equal(releaseAction({ ...base, tag, release }), 'none');
assert.equal(releaseAction({ ...base, sha: 'later-main', tag, release }), 'none');
assert.throws(() => releaseAction({ ...base, tag: {...tag, sha:'elsewhere'} }), /elsewhere/);
assert.throws(() => releaseAction({ ...base, tag: {...tag, type:'tag'} }), /directly/);
assert.throws(() => releaseAction({ ...base, release }), /disagrees/); // Orphan release.
for (const changed of [{tag_name:'wrong'}, {target_commitish:'main'}, {draft:true}, {prerelease:false}, {name:'wrong'}, {body:'wrong'}]) {
    assert.throws(() => releaseAction({ ...base, tag, release:{...release,...changed} }), /disagrees/);
}
for (const pending of [-1, 0.5, '0', NaN]) assert.throws(() => releaseAction({...base,pending}), /pending/);
assert.throws(() => releaseAction({...base,prepared:{}}), /prepared/);
console.log('Release action decision tests passed.');
