// Glisser-déposer des cartes entre les colonnes du tableau Kanban.
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

document.querySelectorAll('.task-dates time').forEach(time => {
    const date = new Date(time.dateTime);
    if (!Number.isNaN(date.getTime())) {
        time.textContent = date.toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
    }
});

const columnDialog = document.querySelector('#column-dialog');
const columnForm = document.querySelector('#column-form');
const columnName = document.querySelector('#column-name');
const columnNameField = document.querySelector('.column-name-field');
const deleteOptions = document.querySelector('.column-delete-options');
const moveTarget = document.querySelector('#column-move-target');
const dialogTitle = document.querySelector('#column-dialog-title');
const dialogDescription = document.querySelector('#column-dialog-description');
const dialogSubmit = document.querySelector('[data-column-submit]');
const dialogError = document.querySelector('.column-dialog-error');
let columnDialogState = null;

async function requestApi(method, url, body) {
    const response = await fetch(url, {
        method,
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken
        },
        ...(body === undefined ? {} : { body: JSON.stringify(body) })
    });
    const result = await response.json();
    if (response.status === 401) {
        window.location.href = '/login';
        throw new Error('Vous devez être connecté.');
    }
    if (!response.ok || !result.success) {
        throw new Error(result.error || 'Une erreur est survenue.');
    }
    return result.data;
}

function openColumnDialog(mode, column = null) {
    columnDialogState = column ? {
        mode,
        id: column.dataset.status,
        name: column.dataset.name,
        position: Number(column.dataset.position),
        taskCount: Number(column.dataset.taskCount)
    } : { mode };

    dialogError.hidden = true;
    dialogError.textContent = '';
    columnForm.reset();
    columnNameField.hidden = mode === 'delete';
    columnName.required = mode !== 'delete';
    deleteOptions.hidden = mode !== 'delete' || columnDialogState.taskCount === 0;

    if (mode === 'create') {
        dialogTitle.textContent = 'Ajouter une colonne';
        dialogDescription.textContent = 'La nouvelle colonne sera ajoutée à droite du tableau.';
        dialogSubmit.textContent = 'Créer la colonne';
    } else if (mode === 'rename') {
        dialogTitle.textContent = 'Renommer la colonne';
        dialogDescription.textContent = '';
        dialogSubmit.textContent = 'Enregistrer';
        columnName.value = columnDialogState.name;
    } else {
        dialogTitle.textContent = `Supprimer « ${columnDialogState.name} » ?`;
        dialogDescription.textContent = columnDialogState.taskCount > 0
            ? `${columnDialogState.taskCount} tâche(s) seront déplacées vers la colonne choisie.`
            : 'Cette colonne sera supprimée du tableau.';
        dialogSubmit.textContent = 'Supprimer';
        dialogSubmit.classList.add('button-danger');
        moveTarget.replaceChildren();
        document.querySelectorAll('.column').forEach(otherColumn => {
            if (otherColumn === column) return;
            const option = document.createElement('option');
            option.value = otherColumn.dataset.status;
            option.textContent = otherColumn.dataset.name;
            moveTarget.append(option);
        });
    }

    if (mode !== 'delete') dialogSubmit.classList.remove('button-danger');
    columnDialog.showModal();
    if (mode !== 'delete') columnName.focus();
}

document.querySelector('[data-add-column]')?.addEventListener('click', () => openColumnDialog('create'));

document.querySelectorAll('[data-column-action]').forEach(button => {
    button.addEventListener('click', async () => {
        const column = button.closest('.column');
        const action = button.dataset.columnAction;
        if (action === 'rename' || action === 'delete') {
            openColumnDialog(action, column);
            return;
        }

        const position = Number(column.dataset.position) + (action === 'move-left' ? -1 : 1);
        try {
            await requestApi('PATCH', `/api/columns/${column.dataset.status}`, { position });
            window.location.reload();
        } catch (error) {
            window.alert(error.message);
        }
    });
});

const taskDialog = document.querySelector('#task-dialog');
const taskEditForm = document.querySelector('#task-edit-form');
const taskDialogError = document.querySelector('.task-dialog-error');
const saveTaskButton = document.querySelector('[data-save-task]');
let editingTaskId = null;

document.querySelectorAll('[data-edit-task]').forEach(button => {
    button.addEventListener('click', async () => {
        button.disabled = true;
        try {
            const task = await requestApi('GET', `/api/tasks/${button.dataset.editTask}`);
            editingTaskId = task.id;
            document.querySelector('#task-title').value = task.title;
            document.querySelector('#task-description').value = task.description || '';
            document.querySelector('#task-column').value = String(task.column_id);
            document.querySelector('#task-priority').value = task.priority;

            const assigneeIds = new Set(task.assignees.map(assignee => String(assignee.id)));
            document.querySelectorAll('[data-task-assignee]').forEach(checkbox => {
                checkbox.checked = assigneeIds.has(checkbox.value);
            });
            taskDialogError.hidden = true;
            taskDialog.showModal();
        } catch (error) {
            window.alert(error.message);
        } finally {
            button.disabled = false;
        }
    });
});

document.querySelectorAll('[data-delete-task]').forEach(form => {
    form.addEventListener('submit', event => {
        const title = form.dataset.taskTitle;
        if (!window.confirm(`Supprimer la tâche « ${title} » ? Cette action est irréversible.`)) {
            event.preventDefault();
        }
    });
});

document.querySelector('[data-close-task-dialog]')?.addEventListener('click', () => taskDialog.close());

taskEditForm?.addEventListener('submit', async event => {
    event.preventDefault();
    taskDialogError.hidden = true;
    saveTaskButton.disabled = true;
    const assigneeIds = Array.from(document.querySelectorAll('[data-task-assignee]:checked'), checkbox => Number(checkbox.value));

    try {
        await requestApi('PATCH', `/api/tasks/${editingTaskId}`, {
            title: document.querySelector('#task-title').value.trim(),
            description: document.querySelector('#task-description').value.trim() || null,
            column_id: Number(document.querySelector('#task-column').value),
            priority: document.querySelector('#task-priority').value,
            assignee_ids: assigneeIds
        });
        window.location.reload();
    } catch (error) {
        taskDialogError.textContent = error.message;
        taskDialogError.hidden = false;
    } finally {
        saveTaskButton.disabled = false;
    }
});

document.querySelector('[data-close-column-dialog]')?.addEventListener('click', () => columnDialog.close());

columnForm?.addEventListener('submit', async event => {
    event.preventDefault();
    dialogError.hidden = true;
    dialogSubmit.disabled = true;

    try {
        if (columnDialogState.mode === 'create') {
            await requestApi('POST', '/api/columns', { name: columnName.value.trim() });
        } else if (columnDialogState.mode === 'rename') {
            await requestApi('PATCH', `/api/columns/${columnDialogState.id}`, { name: columnName.value.trim() });
        } else {
            const body = columnDialogState.taskCount > 0
                ? { move_tasks_to: Number(moveTarget.value) }
                : undefined;
            await requestApi('DELETE', `/api/columns/${columnDialogState.id}`, body);
        }
        window.location.reload();
    } catch (error) {
        dialogError.textContent = error.message;
        dialogError.hidden = false;
    } finally {
        dialogSubmit.disabled = false;
    }
});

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
