let projectGanttScrollLeft=null,projectGanttScrollTop=0;
function captureProjectGanttScroll() {
    const container = document.getElementById('project-frappe-gantt');
    if (container?.clientWidth && container.querySelector('svg.gantt')) {projectGanttScrollLeft=container.scrollLeft;projectGanttScrollTop=container.scrollTop;}
}
function restoreProjectGanttScroll() {
    const container = document.getElementById('project-frappe-gantt');
    if (!container?.clientWidth || !container.querySelector('svg.gantt')) return;
    if (projectGanttScrollLeft === null) {
        const starts = [...container.querySelectorAll('.bar-wrapper.task-row .bar, .bar-wrapper.milestone-row .bar')]
            .map(bar => Number(bar.getAttribute('x'))).filter(Number.isFinite);
        if (!starts.length) return;
        projectGanttScrollLeft = Math.max(0, Math.min(...starts) - 16);
    }
    // The outer wrapper is the actual scroll area; the library's inner one is overflow:visible.
    const inner = container.querySelector('.gantt-container');
    if (inner) inner.scrollLeft = 0;
    container.scrollLeft = projectGanttScrollLeft;
    container.scrollTop = projectGanttScrollTop;
    projectGanttScrollLeft = container.scrollLeft;
}
