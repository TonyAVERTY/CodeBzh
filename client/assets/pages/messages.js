/* CodeBzh — Client : messagerie (reprise du polling) */
// Initialiser lastMessageTime à partir du dernier message affiché par le serveur
const messagesPage = Actions.pageData();
if (messagesPage.lastMsgTime) { lastMessageTime = messagesPage.lastMsgTime; }
