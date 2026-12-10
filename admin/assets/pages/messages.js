/* CodeBzh — Admin : messagerie (recherche de conversation, reprise du polling) */
document.getElementById('conv-search')?.addEventListener('input', function () {
    const term = this.value.toLowerCase();
    document.querySelectorAll('.conv-item[data-conv-name]').forEach(item => {
        item.style.display = item.dataset.convName.includes(term) ? '' : 'none';
    });
});

// Reprendre le polling à partir du dernier message affiché par le serveur
const messagesPage = Actions.pageData();
if (messagesPage.lastMsgTime) { adminLastMsgTime = messagesPage.lastMsgTime; }
