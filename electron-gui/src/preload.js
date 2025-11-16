const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('api', {
  chooseFolder: () => ipcRenderer.invoke('choose-folder'),
  buildInstaller: (opts) => ipcRenderer.invoke('build-installer', opts),
  onLog: (cb) => ipcRenderer.on('build-log', (ev, msg) => cb(msg))
});
