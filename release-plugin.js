/**
 * Builds a release on this machine from a clean checkout of the last commit; no GitHub Actions involved.
 *
 *   npm run release              build releases/<slug>-<version>.zip
 *   npm run release:publish      also tag vX.Y.Z, push the tag, and create the GitHub release if gh is installed
 */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync, execSync } = require('child_process');

const publish = process.argv.includes('--publish');
const repo = __dirname;
const name = path.basename(repo);
const fail = (message) => {
  throw new Error(message);
};

const git = (...a) => execFileSync('git', ['-C', repo, ...a], { encoding: 'utf8' }).trim();
const head = git('rev-parse', 'HEAD');

// The version comes from the committed plugin header, never from unsaved work.
const headers = git('ls-tree', '--name-only', 'HEAD').split('\n').filter((f) => f.endsWith('.php')).map((f) => git('show', `HEAD:${f}`));
const header = headers.find((code) => /^[ \t*]*Plugin Name:/m.test(code)) || '';
const version = (header.match(/^[ \t*]*Version:\s*(\d+\.\d+(?:\.\d+)?)/m) || [])[1];
if (!version) fail('no Version in the plugin header.');
const tag = `v${version}`;

if (publish) {
  git('fetch', 'origin');
  if (git('status', '--porcelain')) fail('commit or stash your changes first.');
  if (git('rev-parse', '--abbrev-ref', 'HEAD') !== 'main') fail('switch to main first.');
  if (head !== git('rev-parse', 'origin/main')) fail('main and origin/main differ; push or pull first.');
  if (git('ls-remote', '--tags', 'origin', `refs/tags/${tag}`)) fail(`${tag} is already on GitHub; raise the version.`);
  if (git('tag', '-l', tag) && git('rev-parse', `${tag}^{commit}`) !== head) fail(`a local ${tag} points at another commit.`);
}

const work = fs.mkdtempSync(path.join(os.tmpdir(), 'bfu-'));
const src = path.join(work, name);
const run = (command) => execSync(command, { cwd: src, stdio: 'inherit' });

// Left out when the plugin has no packager of its own; names match at any depth.
const EXCLUDED = new Set(['node_modules', 'dist', 'tests', 'docs', 'package.json', 'package-lock.json', 'tsconfig.json', 'composer.json', 'composer.lock', 'release-plugin.js']);
const keep = (file) => {
  const base = path.basename(file);
  return !base.startsWith('.git') && !EXCLUDED.has(base) && !/[\\/]resources[\\/](ts|scss)$/.test(file);
};

try {
  // A clean checkout with LF endings, like the Actions runner had.
  execFileSync('git', ['clone', '--quiet', '-c', 'core.autocrlf=false', '-c', 'core.longpaths=true', '--no-checkout', repo, src], { stdio: 'inherit' });
  execFileSync('git', ['-C', src, 'checkout', '--quiet', '--detach', head], { stdio: 'inherit' });

  if (fs.existsSync(path.join(src, 'composer.json'))) run('composer install --no-dev --optimize-autoloader --no-interaction --no-progress');
  run('npm ci --prefer-offline --no-audit --no-fund');

  const manifest = JSON.parse(fs.readFileSync(path.join(src, 'package.json'), 'utf8'));
  const dist = path.join(src, 'dist');
  if (manifest.scripts.package) {
    run('npm run package');
  } else {
    run('npm run build');
    const slug = manifest.name;
    const stage = path.join(work, 'stage');
    for (const entry of fs.readdirSync(src)) {
      if (keep(path.join(src, entry))) fs.cpSync(path.join(src, entry), path.join(stage, slug, entry), { recursive: true, filter: keep });
    }
    const lint = (dir) => fs.readdirSync(dir, { withFileTypes: true }).forEach((e) => {
      const file = path.join(dir, e.name);
      if (e.isDirectory() && e.name !== 'vendor') lint(file);
      else if (e.isFile() && e.name.endsWith('.php')) execFileSync('php', ['-l', file], { stdio: 'pipe' });
    });
    lint(path.join(stage, slug));
    fs.mkdirSync(dist, { recursive: true });
    // Windows' own tar writes zips; Git Bash's tar does not.
    const tar = process.platform === 'win32' ? path.join(process.env.SystemRoot, 'System32', 'tar.exe') : 'bsdtar';
    execFileSync(tar, ['-a', '-cf', path.join(dist, `${slug}.zip`), '-C', stage, slug], { stdio: 'inherit' });
  }

  // The plugin's slug is the zip's name; the repository folder may be called something else.
  const zips = fs.readdirSync(dist).filter((f) => f.endsWith('.zip'));
  if (zips.length !== 1) fail(`expected one zip from the build, found ${zips.length}.`);
  const built = path.join(dist, zips[0]);
  const slug = path.basename(zips[0], '.zip');
  const zip = path.join(repo, 'releases', `${slug}-${version}.zip`);
  fs.mkdirSync(path.dirname(zip), { recursive: true });
  fs.copyFileSync(built, zip);
  console.log(`\n✔ ${slug} ${version} (${head.slice(0, 7)}): ${zip}`);

  if (publish) {
    if (!git('tag', '-l', tag)) git('tag', '-a', tag, '-m', `${slug} ${tag}`);
    git('push', 'origin', `refs/tags/${tag}`);
    console.log(`✔ Tag ${tag} pushed.`);
    let hasGh = true;
    try {
      execFileSync('gh', ['--version'], { stdio: 'pipe' });
    } catch {
      hasGh = false;
    }
    if (hasGh) {
      // The asset keeps the plain <slug>.zip name the old releases used.
      execFileSync('gh', ['release', 'create', tag, built, '--verify-tag', '--title', `${slug} ${tag}`, '--generate-notes', '--latest'], { cwd: repo, stdio: 'inherit' });
    } else {
      console.log('! gh is not installed: the tag is up, but no GitHub release with the zip was made.');
    }
  }
} finally {
  fs.rmSync(work, { recursive: true, force: true, maxRetries: 5, retryDelay: 500 });
}
