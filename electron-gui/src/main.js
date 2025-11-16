const { app, BrowserWindow, ipcMain, dialog } = require('electron');
const path = require('path');
const fs = require('fs');
const { spawn } = require('child_process');

function createWindow() {
  const w = new BrowserWindow({
    width: 760, height: 720,
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false
    }
  });
  w.loadFile(path.join(__dirname, 'index.html'));
}

app.whenReady().then(createWindow);

ipcMain.handle('choose-folder', async () => {
  const res = await dialog.showOpenDialog({ properties: ['openDirectory'] });
  if (res.canceled) return null;
  return res.filePaths[0];
});

ipcMain.handle('build-installer', async (ev, opts) => {
  if (!opts.src || !opts.out) return 'missing paths';
  try {
    const projectRoot = path.resolve(__dirname, '..'); // start at electron-gui
    // Sometimes this script is run from inside the electron-gui folder; the
    // repository root (where `resources/` lives) is one level up from that.
    // Check both locations and use the one containing `resources/`.
    const candidateRoots = [projectRoot, path.resolve(projectRoot, '..')];
    let repoRoot = projectRoot;
    let foundResources = false;
    for (const r of candidateRoots) {
      if (fs.existsSync(path.join(r, 'resources'))) {
        repoRoot = r;
        foundResources = true;
        break;
      }
    }
    // fallback to projectRoot if none found
    const encoder = path.join(repoRoot, 'app-src', 'encoder.php');
    if (!fs.existsSync(encoder)) return 'encoder.php not found: ' + encoder;

    const encodedDest = path.join(opts.out, 'staging', 'www');
    await ensureDir(encodedDest);

    const args = [encoder, 'encode', opts.src, encodedDest];
    if (opts.key) args.push(`--key=${opts.key}`);
    if (opts.hosts) args.push(`--host=${opts.hosts}`);

    await runCommand('php', args, ev);

    const resDir = path.join(repoRoot, 'resources');
    const apacheSrc = path.join(resDir, 'portable-apache');
    const phpSrc = path.join(resDir, 'portable-php');
    if (!fs.existsSync(apacheSrc) || !fs.existsSync(phpSrc)) {
      ev.sender.send('build-log', 'resources/portable-apache or portable-php not found. Place them in resources folder. Looked in: ' + candidateRoots.map(p=>path.join(p,'resources')).join(', '));
      return 'missing runtimes';
    }

    const staging = path.join(opts.out, 'staging');
    copyDir(apacheSrc, path.join(staging, 'apache'));
    copyDir(phpSrc, path.join(staging, 'php'));

    const templates = path.join(repoRoot, 'build-scripts', 'templates');
    copyDir(templates, staging);

    const cfgDir = path.join(staging, 'config');
    if (!fs.existsSync(cfgDir)) fs.mkdirSync(cfgDir, { recursive: true });
    const dbSample = "<?php\n// DB placeholder: installer will overwrite\nreturn [ 'host'=>'localhost','port'=>3306,'user'=>'root','pass'=>'','name'=>'myapp_db' ];\n";
    fs.writeFileSync(path.join(cfgDir, 'db.php'), dbSample, 'utf8');

    ev.sender.send('build-log', 'Staging prepared at ' + staging);

    const buildPs = path.join(repoRoot, 'build-scripts', 'build.ps1');
    if (!fs.existsSync(buildPs)) {
      ev.sender.send('build-log', 'build.ps1 not found: ' + buildPs + '. Looked in: ' + candidateRoots.map(p=>path.join(p,'build-scripts','build.ps1')).join(', '));
      return 'missing build script';
    }

    await runCommand('powershell', ['-ExecutionPolicy','Bypass','-File', buildPs, '-Staging', staging, '-OutDir', opts.out], ev);

    ev.sender.send('build-log', 'Build script finished. Check dist folder in output path.');

    return 'OK';
  } catch (err) {
    ev.sender.send('build-log', 'Error: ' + err.message);
    return 'error';
  }
});

function runCommand(cmd, args, ev) {
  return new Promise((resolve, reject) => {
    const proc = spawn(cmd, args, { shell: false });
    proc.stdout.on('data', (d) => ev.sender.send('build-log', d.toString()));
    proc.stderr.on('data', (d) => ev.sender.send('build-log', 'ERR: ' + d.toString()));
    proc.on('close', (c) => {
      ev.sender.send('build-log', `${cmd} exited ${c}`);
      resolve();
    });
    proc.on('error', (e) => {
      ev.sender.send('build-log', `exec error: ${e.message}`);
      reject(e);
    });
  });
}

function ensureDir(p) {
  return new Promise((resolve, reject) => {
    fs.mkdir(p, { recursive: true }, (err) => err ? reject(err) : resolve());
  });
}

function copyDir(src, dest) {
  if (!fs.existsSync(src)) return;
  const ncp = (s,d) => {
    if (!fs.existsSync(d)) fs.mkdirSync(d, { recursive: true });
    for (const item of fs.readdirSync(s)) {
      const srcp = path.join(s,item);
      const destp = path.join(d,item);
      if (fs.statSync(srcp).isDirectory()) ncp(srcp,destp);
      else fs.copyFileSync(srcp,destp);
    }
  };
  ncp(src,dest);
}
