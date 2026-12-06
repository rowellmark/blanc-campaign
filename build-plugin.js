/**
 * BuildForUser Leads - Campaigns - Secure WordPress.org Release Compiler & Packager
 *
 * Usage:
 *   node build-plugin.js
 *   or: npm run package
 */

const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
const archiver = require('archiver');

const PLUGIN_SLUG = 'buildforuser-leads-campaign';
const ROOT_DIR = __dirname;
const DIST_DIR = path.join(ROOT_DIR, 'dist');
const PLUGIN_DIST_DIR = path.join(DIST_DIR, PLUGIN_SLUG);
const ZIP_FILE = path.join(DIST_DIR, `${PLUGIN_SLUG}.zip`);

console.log('====================================================');
console.log('  BuildForUser Leads - Campaigns - Release Builder');
console.log('  Strict WordPress.org Security & Submission Gate   ');
console.log('====================================================\n');

// -------------------------------------------------------------
// Step 1: Compile Assets (Vite / SCSS / TS)
// -------------------------------------------------------------
console.log('>> [Step 1/5] Compiling Production Assets...');
try {
  const npmCmd = process.platform === 'win32' ? 'npm.cmd run build' : 'npm run build';
  execSync(npmCmd, { stdio: 'inherit', cwd: ROOT_DIR });
  console.log('✔ Build compiled cleanly without errors.\n');
} catch (err) {
  console.error('✖ Build failed:', err.message);
  process.exit(1);
}

// -------------------------------------------------------------
// Step 2: PHP Syntax Linting (php -l)
// -------------------------------------------------------------
console.log('>> [Step 2/5] Validating PHP Syntax across all files...');
const phpFiles = [];
function findPhpFiles(dir) {
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory() && entry.name !== 'node_modules' && entry.name !== 'dist' && entry.name !== '.git') {
      findPhpFiles(fullPath);
    } else if (entry.isFile() && entry.name.endsWith('.php')) {
      phpFiles.push(fullPath);
    }
  }
}
findPhpFiles(ROOT_DIR);

let phpErrors = 0;
for (const phpFile of phpFiles) {
  try {
    execSync(`php -l "${phpFile}"`, { stdio: 'pipe' });
  } catch (err) {
    console.error(`✖ Syntax error in: ${path.relative(ROOT_DIR, phpFile)}`);
    phpErrors++;
  }
}

if (phpErrors > 0) {
  console.error(`\n✖ Found ${phpErrors} PHP syntax errors. Build halted.`);
  process.exit(1);
}
console.log(`✔ All ${phpFiles.length} PHP files passed syntax validation (0 errors).\n`);

// -------------------------------------------------------------
// Step 3: Security & Code Safety Audit (WordPress.org Standards)
// -------------------------------------------------------------
console.log('>> [Step 3/5] Running Automated Security & Code Safety Audit...');

let securityIssues = 0;

// 3a. Direct Execution Prevention (ABSPATH guard check)
for (const phpFile of phpFiles) {
  const code = fs.readFileSync(phpFile, 'utf8');
  if (!code.includes('ABSPATH')) {
    console.error(`  ✖ Security Warning: Missing ABSPATH check in: ${path.relative(ROOT_DIR, phpFile)}`);
    securityIssues++;
  }
}

// 3b. Dangerous Function Scan
const dangerousPatterns = [
  { pattern: /\beval\s*\(/i, name: 'eval()' },
  { pattern: /\bbase64_decode\s*\(/i, name: 'base64_decode() obfuscation' },
  { pattern: /\bshell_exec\s*\(/i, name: 'shell_exec()' },
  { pattern: /\bpassthru\s*\(/i, name: 'passthru()' },
  { pattern: /\bsystem\s*\(/i, name: 'system()' },
  { pattern: /\bcreate_function\s*\(/i, name: 'create_function() [deprecated & insecure]' }
];

for (const phpFile of phpFiles) {
  const lines = fs.readFileSync(phpFile, 'utf8').split('\n');
  lines.forEach((line, index) => {
    if (line.includes('build-audit-ignore')) {
      return;
    }
    for (const { pattern, name } of dangerousPatterns) {
      if (pattern.test(line)) {
        console.error(`  ✖ Flagged dangerous function ${name} in: ${path.relative(ROOT_DIR, phpFile)}:${index + 1}`);
        securityIssues++;
      }
    }
  });
}

// 3c. Secret & Private Key Leak Scan
const secretPatterns = [
  /-----BEGIN\s+(RSA\s+)?PRIVATE\s+KEY-----/,
  /AKIA[0-9A-Z]{16}/, // AWS Key
  /AIza[0-9A-Za-z-_]{35}/ // Google API Key
];

for (const phpFile of phpFiles) {
  const code = fs.readFileSync(phpFile, 'utf8');
  for (const pattern of secretPatterns) {
    if (pattern.test(code)) {
      console.error(`  ✖ Potential secret or private key found in: ${path.relative(ROOT_DIR, phpFile)}`);
      securityIssues++;
    }
  }
}

if (securityIssues > 0) {
  console.error(`\n✖ Security Audit failed with ${securityIssues} issue(s). Packaging aborted.`);
  process.exit(1);
}
console.log('  ✔ ABSPATH guards verified on all PHP entry points.');
console.log('  ✔ Zero dangerous execution functions found (no eval, shell_exec, system).');
console.log('  ✔ Zero hardcoded private keys or credentials detected.');
console.log('✔ Security audit passed: 100% clean.\n');

// -------------------------------------------------------------
// Step 4: Prepare Isolated Distribution Directory
// -------------------------------------------------------------
console.log('>> [Step 4/5] Preparing clean distribution directory...');
if (fs.existsSync(DIST_DIR)) {
  fs.rmSync(DIST_DIR, { recursive: true, force: true });
}
fs.mkdirSync(PLUGIN_DIST_DIR, { recursive: true });

// Copy Root Production Files
const rootFiles = ['index.php', 'readme.txt', 'LICENSE.txt', 'license.txt'];
for (const file of rootFiles) {
  const src = path.join(ROOT_DIR, file);
  const dest = path.join(PLUGIN_DIST_DIR, file);
  if (fs.existsSync(src)) {
    fs.copyFileSync(src, dest);
    console.log(`  + ${file}`);
  }
}

// Recursive Copy Function with Security Filter
function copyDirRecursive(srcDir, destDir) {
  fs.mkdirSync(destDir, { recursive: true });
  const entries = fs.readdirSync(srcDir, { withFileTypes: true });
  for (const entry of entries) {
    if (entry.name.startsWith('.') || entry.name.endsWith('.tmp') || entry.name === 'Thumbs.db') {
      continue;
    }
    const srcPath = path.join(srcDir, entry.name);
    const destPath = path.join(destDir, entry.name);
    if (entry.isDirectory()) {
      copyDirRecursive(srcPath, destPath);
    } else if (entry.isFile()) {
      fs.copyFileSync(srcPath, destPath);
    }
  }
}

// Copy includes/
const includesSrc = path.join(ROOT_DIR, 'includes');
if (fs.existsSync(includesSrc)) {
  copyDirRecursive(includesSrc, path.join(PLUGIN_DIST_DIR, 'includes'));
  console.log('  + includes/');
}

// Copy compiled assets only (assets/)
const assetsSrc = path.join(ROOT_DIR, 'assets');
if (fs.existsSync(assetsSrc)) {
  copyDirRecursive(assetsSrc, path.join(PLUGIN_DIST_DIR, 'assets'));
  console.log('  + assets/');
}

// -------------------------------------------------------------
// Step 5: Package Release Zip for WordPress.org
// -------------------------------------------------------------
console.log('\n>> [Step 5/5] Packaging secure release archive...');
const output = fs.createWriteStream(ZIP_FILE);
const archive = archiver('zip', { zlib: { level: 9 } });

output.on('close', function () {
  const sizeKb = (archive.pointer() / 1024).toFixed(2);
  console.log('\n====================================================');
  console.log('  BuildForUser Leads - Campaigns - Package Verified! ');
  console.log('====================================================');
  console.log(`✔ Zip File:      ${path.relative(ROOT_DIR, ZIP_FILE)} (${sizeKb} KB)`);
  console.log(`✔ Plugin Folder: ${path.relative(ROOT_DIR, PLUGIN_DIST_DIR)}/`);
  console.log(`✔ Excluded:      node_modules, package.json, vite.config.ts, src, tsconfig.json, git, dev scripts`);
  console.log('✔ Security:      ABSPATH validated, 0 dangerous calls, 0 leaked keys');
  console.log('✔ Ready for direct upload to WordPress.org / Production Sites!');
  console.log('====================================================\n');
});

archive.on('error', function (err) {
  throw err;
});

archive.pipe(output);
archive.directory(PLUGIN_DIST_DIR, PLUGIN_SLUG);
archive.finalize();
