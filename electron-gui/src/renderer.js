window.addEventListener('DOMContentLoaded', () => {
  const src = document.getElementById('src');
  const out = document.getElementById('out');
  const btnSrc = document.getElementById('btnSrc');
  const btnOut = document.getElementById('btnOut');
  const btnBuild = document.getElementById('btnBuild');
  const log = document.getElementById('log');
  const license = document.getElementById('license');
  const hosts = document.getElementById('hosts');

  btnSrc.addEventListener('click', async () => {
    const p = await window.api.chooseFolder();
    if (p) src.value = p;
  });

  btnOut.addEventListener('click', async () => {
    const p = await window.api.chooseFolder();
    if (p) out.value = p;
  });

  btnBuild.addEventListener('click', async () => {
    log.textContent = '';
    if (!src.value || !out.value) {
      append('Select source and output folder first.');
      return;
    }
    append('Starting build...');
    const res = await window.api.buildInstaller({
      src: src.value, out: out.value, key: license.value, hosts: hosts.value
    });
    append('Build finished: ' + res);
  });

  function append(s) {
    log.textContent += s + '\n';
    log.scrollTop = log.scrollHeight;
  }

  window.api.onLog((msg) => {
    append(msg);
  });
});
