/* CodeBzh — Admin : aperçu d'un document financier (export PDF) */
function downloadDoc() {
    const el       = document.querySelector('.document');
    const raw      = Actions.pageData().pdfName || 'document';
    const filename = raw.replace(/[^A-Za-z0-9\-]/g, '-').replace(/-+/g, '-') + '.pdf';

    const btn      = document.getElementById('btn-dl');
    const origHTML = btn.innerHTML;
    btn.disabled   = true;
    btn.classList.add('loading');
    btn.innerHTML  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg> Génération…';

    html2pdf()
        .set({
            margin:      [12, 16, 12, 16],
            filename:    filename,
            image:       { type: 'jpeg', quality: 0.99 },
            html2canvas: { scale: 2, useCORS: true, logging: false, backgroundColor: '#ffffff' },
            jsPDF:       { unit: 'mm', format: 'a4', orientation: 'portrait' }
        })
        .from(el)
        .save()
        .then(() => {
            btn.disabled = false;
            btn.classList.remove('loading');
            btn.innerHTML = origHTML;
        })
        .catch(() => {
            btn.disabled = false;
            btn.classList.remove('loading');
            btn.innerHTML = origHTML;
        });
}
Actions.register({ downloadDoc });
