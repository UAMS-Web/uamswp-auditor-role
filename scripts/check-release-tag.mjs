#!/usr/bin/env node
// Check a release tag before the release workflow builds from it.
//
// The ZIP and the checksum list are named after the tag, so a tag on the wrong
// commit ships that commit's code under the tag's version. This fails unless:
//
// - the tag is `v` and a version (`v1.2.3`),
// - the main file's Version header at the tag is that version,
// - readme.txt's Stable tag at the tag is that version, and its changelog has
//   an entry for it,
// - the tagged commit is on the main branch, so it was merged, not only pushed.
//
// It reads the files as they are at the tag, not the working tree, and runs
// git in the current directory.
//
// Usage: node scripts/check-release-tag.mjs <tag> [--main <ref>]
//   --main  the main branch as fetched (default origin/main)
// Exit:  0 = the tag may be released; 1 = it may not; 2 = usage or git failed.

import { execFileSync, spawnSync } from 'node:child_process';

const slug = 'uamswp-auditor-role';

const args = process.argv.slice(2);
const mainFlag = args.indexOf('--main');
const main = mainFlag >= 0 ? args.splice(mainFlag, 2)[1] : 'origin/main';
const tag = args[0];

if (!tag || !main) {
  console.error('Usage: node scripts/check-release-tag.mjs <tag> [--main <ref>]');
  process.exit(2);
}

function show(path) {
  try {
    return execFileSync('git', ['show', `${tag}:${path}`], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
  } catch {
    console.error(`Cannot read ${path} at ${tag}.`);
    process.exit(2);
  }
}

function commit(ref) {
  const result = spawnSync('git', ['rev-parse', '--verify', '--quiet', `${ref}^{commit}`], { encoding: 'utf8' });

  return result.status === 0 ? result.stdout.trim() : null;
}

const problems = [];
const version = /^v(\d+\.\d+\.\d+)$/.exec(tag)?.[1];

if (!version) {
  problems.push(`The tag ${tag} is not v and a version, such as v1.2.3.`);
}

if (!commit(tag)) {
  console.error(`No commit for ${tag}.`);
  process.exit(2);
}

const header = /^\s*\*\s*Version:\s*(\S+)/m.exec(show(`${slug}.php`))?.[1];
const readme = show('readme.txt');
const stable = /^Stable tag:\s*(\S+)/m.exec(readme)?.[1];

if (version && header !== version) {
  problems.push(`The Version header in ${slug}.php is ${header ?? 'missing'}, not ${version}.`);
}

if (version && stable !== version) {
  problems.push(`The Stable tag in readme.txt is ${stable ?? 'missing'}, not ${version}.`);
}

if (version && !readme.split('\n').some((line) => line.trim() === `= ${version} =`)) {
  problems.push(`readme.txt has no changelog entry "= ${version} =".`);
}

if (!commit(main)) {
  console.error(`No commit for ${main}; fetch it first.`);
  process.exit(2);
}

if (spawnSync('git', ['merge-base', '--is-ancestor', `${tag}^{commit}`, main]).status !== 0) {
  problems.push(`The commit ${tag} points at is not on ${main}.`);
}

for (const problem of problems) {
  console.error(problem);
}

if (problems.length > 0) {
  process.exit(1);
}

console.log(`${tag} matches version ${version} and is on ${main}.`);
