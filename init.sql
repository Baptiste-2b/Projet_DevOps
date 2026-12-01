CREATE TABLE IF NOT EXISTS tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    assignee VARCHAR(100) DEFAULT 'Non assigné',
    status ENUM('todo', 'in_progress', 'done') DEFAULT 'todo'
);