<script>
(() => {
    const tabs = ['overview','tasks','messages','documents','time','proceedings','history'];
    const hash = location.hash.slice(1);
    const target = hash === 'reply-draft' || /^message-\d+$/.test(hash) ? 'messages' : (/^task-\d+$/.test(hash) || hash === 'new-task' ? 'tasks' : hash);
    document.documentElement.dataset.initialCaseTab = tabs.includes(target) ? target : @json($initialCaseTab);
})();
</script>
<style>
html[data-initial-case-tab] [data-case-tab]{display:none!important}
html[data-initial-case-tab="overview"] [data-case-tab="overview"],html[data-initial-case-tab="tasks"] [data-case-tab="tasks"],html[data-initial-case-tab="messages"] [data-case-tab="messages"],html[data-initial-case-tab="documents"] [data-case-tab="documents"],html[data-initial-case-tab="time"] [data-case-tab="time"],html[data-initial-case-tab="proceedings"] [data-case-tab="proceedings"],html[data-initial-case-tab="history"] [data-case-tab="history"]{display:block!important}
</style>
