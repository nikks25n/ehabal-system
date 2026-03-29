// Global dialog box for feedback
function showGlobalDialog(msg) {
  let dlg = document.getElementById('global-dialog');
  if (!dlg) {
    dlg = document.createElement('div');
    dlg.id = 'global-dialog';
    dlg.style.position = 'fixed';
    dlg.style.top = '50%';
    dlg.style.left = '50%';
    dlg.style.transform = 'translate(-50%, -50%)';
    dlg.style.background = '#fff';
    dlg.style.border = '2px solid #333';
    dlg.style.padding = '24px 32px';
    dlg.style.zIndex = '9999';
    dlg.style.boxShadow = '0 2px 16px rgba(0,0,0,0.2)';
    dlg.style.fontSize = '1.1em';
    dlg.style.borderRadius = '8px';
    dlg.style.textAlign = 'center';
    const btn = document.createElement('button');
    btn.textContent = 'OK';
    btn.style.marginTop = '16px';
    btn.onclick = () => { dlg.remove(); };
    dlg.appendChild(document.createTextNode(msg));
    dlg.appendChild(document.createElement('br'));
    dlg.appendChild(btn);
    document.body.appendChild(dlg);
  } else {
    dlg.childNodes[0].textContent = msg;
    dlg.style.display = 'block';
  }
}
