// Glisser-déposer des cartes entre les colonnes du tableau Kanban.
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

document.querySelectorAll('.task-card').forEach(card => {
    card.addEventListener('dragstart', () => card.classList.add('dragging'));
    card.addEventListener('dragend', () => card.classList.remove('dragging'));
});

document.querySelectorAll('.column').forEach(column => {
    column.addEventListener('dragover', event => {
        event.preventDefault();
        column.classList.add('drag-over');
    });
    column.addEventListener('dragleave', () => column.classList.remove('drag-over'));
    column.addEventListener('drop', async event => {
        event.preventDefault();
        column.classList.remove('drag-over');
        const card = document.querySelector('.dragging');
        if (!card) return;

        const list = column.querySelector('.task-list');
        const emptyMessage = list.querySelector('.empty');
        if (emptyMessage) emptyMessage.remove();
        list.appendChild(card);

        try {
            const response = await fetch('/tasks/status', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify({ id: card.dataset.id, status: column.dataset.status })
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.error || 'Impossible de déplacer cette tâche.');
            }
            window.location.reload();
        } catch (error) {
            window.alert(error.message);
            window.location.reload();
        }
    });
});
