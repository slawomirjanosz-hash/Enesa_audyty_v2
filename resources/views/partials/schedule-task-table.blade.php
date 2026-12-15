function renderGanttTaskList() {
    const container = document.getElementById('gantt-task-list');
    if (!container) return;
    if (!projectTimelineItems.length) {container.innerHTML='<div class="empty">Brak zadań w harmonogramie.</div>';return;}
    const showCost = @json($scheduleCostsVisible ?? true);
    const currency = new Intl.NumberFormat('pl-PL', {style:'currency',currency:'PLN'});
    const cents = task => task.schedule_cost == null ? null : Math.round(Number(task.schedule_cost)*100);
    const total = projectTimelineItems.reduce((sum,task) => sum + (cents(task) ?? 0),0);
    const rows = projectTimelineItems.map((task,index) => {
        const timing=ganttTaskTiming(task), dependency=task.dependencies ? projectTimelineItems.find(item=>item.id===task.dependencies)?.name || '—' : '—';
        const actions=projectCanEdit ? '<div class="mini-actions"><button class="mini-btn edit list-edit" data-index="'+index+'" title="Edytuj">✎</button><button class="mini-btn delete list-delete" data-index="'+index+'" title="Usuń">×</button><button class="mini-btn move list-up" data-index="'+index+'" title="Przesuń wyżej" '+(index===0?'disabled':'')+'>↑</button><button class="mini-btn move list-down" data-index="'+index+'" title="Przesuń niżej" '+(index===projectTimelineItems.length-1?'disabled':'')+'>↓</button></div>' : '';
        const slider=projectCanEdit ? '<div class="progress-wrap"><input class="list-progress" data-index="'+index+'" type="range" min="0" max="100" value="'+task.progress+'"><strong>'+task.progress+'%</strong></div>' : task.progress+'%';
        const checkbox=projectCanEdit ? '<td class="gantt-select-cell"><input class="gantt-task-check" type="checkbox" value="'+task.db_id+'" aria-label="Zaznacz zadanie '+escapeProjectHtml(task.name)+'"></td>' : '';
        const milestoneBadge=task.is_milestone?'<span class="milestone-badge">◆ Kamień milowy</span>':'';
        return '<tr id="{{ $scheduleTaskPrefix ?? 'project' }}-task-'+task.db_id+'" tabindex="-1" class="'+(timing.status==='done'?'done-row':timing.status==='overdue'?'overdue-row':'')+'">'+checkbox+'<td><strong>'+escapeProjectHtml(task.name)+'</strong>'+(!task.start||!task.end?'<br><small>Brak pełnych dat — uzupełnij w edycji</small>':'')+milestoneBadge+'<br><small>Zależne od: '+escapeProjectHtml(dependency)+'</small></td><td>'+escapeProjectHtml(task.assignee||'—')+'</td><td>'+escapeProjectHtml((task.participant_names||[]).join(', ')||'—')+'</td><td data-sort-value="'+(cents(task) ?? '')+'">'+(cents(task) == null?'—':currency.format(cents(task)/100))+'</td><td title="'+escapeProjectHtml(task.description||'')+'">'+escapeProjectHtml(task.description ? (task.description.length>55?task.description.slice(0,55)+'…':task.description) : '—')+'</td><td>'+(task.end?localDate(task.end):'—')+'</td><td>'+slider+'</td><td><span class="task-status '+timing.status+'">'+timing.label+'</span></td><td><span class="days-value '+(timing.days<0?'late':'ok')+'">'+timing.daysLabel+'</span></td><td>'+actions+'</td></tr>';
    }).join('');
    const bulkToolbar=projectCanEdit ? '<div class="gantt-bulk-toolbar"><span class="gantt-bulk-count">Nie zaznaczono zadań</span><button type="button" class="gantt-bulk-delete" disabled><i class="ti ti-trash"></i> Usuń zaznaczone</button></div>' : '';
    const selectAllHeader=projectCanEdit ? '<th class="gantt-select-cell"><input class="gantt-check-all" type="checkbox" aria-label="Zaznacz wszystkie zadania" title="Zaznacz wszystkie"></th>' : '';
    container.innerHTML=bulkToolbar+'<div style="overflow-x:auto"><table class="gantt-list-table"><thead><tr>'+selectAllHeader+'<th>Zadanie</th><th>Osoba odpowiedzialna</th><th>Osoby zaangażowane</th><th>Koszt</th><th>Opis</th><th>Termin</th><th>Wykonanie</th><th>Status</th><th>Dni</th><th style="text-align:right">Akcje</th></tr></thead><tbody>'+rows+'</tbody><tfoot><tr><th scope="row" colspan="'+(projectCanEdit?4:3)+'">Suma kosztów</th><td><strong>'+currency.format(total/100)+'</strong></td><td colspan="6"></td></tr></tfoot></table></div>';
    if(!showCost){container.querySelectorAll('thead tr,tbody tr').forEach(row=>row.children[projectCanEdit?4:3]?.remove());container.querySelector('tfoot')?.remove();}
    container.querySelector('.gantt-check-all')?.addEventListener('change',event=>{container.querySelectorAll('.gantt-task-check').forEach(checkbox=>checkbox.checked=event.target.checked);updateGanttBulkControls();});
    container.querySelectorAll('.gantt-task-check').forEach(checkbox=>checkbox.addEventListener('change',updateGanttBulkControls));
    container.querySelector('.gantt-bulk-delete')?.addEventListener('click',deleteSelectedGanttTasks);
    container.querySelectorAll('.list-edit').forEach(button=>button.addEventListener('click',()=>openGanttTaskModal(projectTimelineItems[Number(button.dataset.index)].id)));
    container.querySelectorAll('.list-delete').forEach(button=>button.addEventListener('click',()=>deleteGanttTask(Number(button.dataset.index))));
    container.querySelectorAll('.list-up').forEach(button=>button.addEventListener('click',()=>moveGanttTask(Number(button.dataset.index),-1)));
    container.querySelectorAll('.list-down').forEach(button=>button.addEventListener('click',()=>moveGanttTask(Number(button.dataset.index),1)));
    container.querySelectorAll('.list-progress').forEach(slider=>slider.addEventListener('change',()=>{const task=projectTimelineItems[Number(slider.dataset.index)];saveGanttChange(task,task.start,task.end,Number(slider.value)).then(()=>renderGanttTaskList()).catch(error=>alert(error.message));}));
}
