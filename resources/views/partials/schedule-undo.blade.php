const ganttHistory = projectCanEdit ? ProjectGanttUndo.create({
    button: document.getElementById('gantt-undo'),
    surface: document.getElementById('project-frappe-gantt'),
    table: document.getElementById('gantt-task-list'),
    url: @json($scheduleUndoUrl), csrf: projectCsrfToken,
    apply: tasks => {
        projectTimelineItems.splice(0, projectTimelineItems.length, ...tasks);
        renderProjectGantt();
    },
}) : null;
const saveGanttGesture = projectCanEdit ? ProjectGanttUndo.batch(changes => ganttHistory.run(async () => {
    const tokens = [];
    try {
        for (const {id,payload} of changes) {
            const source = projectTimelineItems.find(item => item.id === id);
            if (!source) continue;
            const response = await fetch(source.update_url, {
                method:'PATCH', headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':projectCsrfToken},
                body:JSON.stringify(payload),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Nie udało się zapisać zmiany harmonogramu.');
            if (data.gantt_undo_token) tokens.push(data.gantt_undo_token);
            (data.project_tasks || [data]).forEach(updated => {
                const index = projectTimelineItems.findIndex(item => item.id === updated.id);
                if (index >= 0) projectTimelineItems[index] = updated;
            });
        }
    } finally {
        ganttHistory.remember(tokens);
        renderProjectGantt();
    }
})) : null;
async function saveGanttChange(task, start, end, progress) {
    if (!projectCanEdit) return;
    const source = projectTimelineItems.find(item => item.id === task.id);
    if (!source) return;
    const payload = {progress:Math.round(progress ?? task.progress ?? 0),gantt_undo:true};
    if (start && end) {
        payload.start_date = localDate(start);
        payload.due_date = source.is_milestone ? payload.start_date : localDate(end);
    }
    return saveGanttGesture({id:task.id,payload});
}

const reportedGanttErrors = new WeakSet();
function handleGanttChangeError(error) {
    if (reportedGanttErrors.has(error)) return;
    reportedGanttErrors.add(error);
    alert(error.message);
    renderProjectGantt();
}
