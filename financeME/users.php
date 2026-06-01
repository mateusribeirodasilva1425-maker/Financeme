<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/database.php';

$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'create' || $action === 'update') {
        $username = trim($_POST['username']);
        $password = trim($_POST['password']);
        $email = trim($_POST['email']);

        if ($action === 'create') {
            $st = $db->prepare("INSERT INTO users (username, password, email) VALUES (?,?,?)");
            $ok = $st->execute([$username, $password, $email]);
        } else {
            if ($password !== '') {
                $st = $db->prepare("UPDATE users SET username=?, password=?, email=? WHERE id=?");
                $ok = $st->execute([$username, $password, $email, $id]);
            } else {
                $st = $db->prepare("UPDATE users SET username=?, email=? WHERE id=?");
                $ok = $st->execute([$username, $email, $id]);
            }
        }
        echo json_encode(['ok' => $ok]);
        exit;
    }

    if ($action === 'delete') {
        if ($id === 1) {
            echo json_encode(['ok' => false, 'error' => 'Não é possível excluir o usuário administrador principal.']);
            exit;
        }
        $st = $db->prepare("DELETE FROM users WHERE id=?");
        $ok = $st->execute([$id]);
        echo json_encode(['ok' => $ok]);
        exit;
    }
}

$users = $db->query("SELECT id, username, email FROM users ORDER BY username ASC")->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/header.php';
?>

<div class="p-6 max-w-7xl mx-auto">
    <div class="flex justify-between items-center mb-8">
    <h2 style="font-size: 9em; position: relative; left: 20px; top: -20px;">
  Usuários
</h2>
        <button onclick="openUserModal()" class="bg-primary text-white px-6 py-2.5 rounded-xl font-bold shadow-lg hover:bg-opacity-90 transition-all flex items-center gap-2">
            <i class="fa-solid fa-plus"></i>
        </button>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <table class="table-list w-full text-left border-collapse">
            <thead>
                <tr class="bg-gray-50 text-xs font-bold text-gray-500 uppercase border-b border-gray-100">
                    <th class="px-6 py-4">ID</th>
                    <th class="px-6 py-4">Usuário</th>
                    <th class="px-6 py-4">E-mail</th>
                    <th class="px-6 py-4 text-right">Ações</th>
                </tr>
            </thead>
            <tbody class="text-sm text-gray-700">
                <?php foreach($users as $user): ?>
                <tr class="border-b border-gray-50 hover:bg-gray-50 transition-colors">
<td data-label="ID" class="px-6 py-4"><?= $user['id'] ?></td>
	                    <td data-label="Usuário" class="px-6 py-4 font-semibold"><?= htmlspecialchars($user['username']) ?></td>
	                    <td data-label="E-mail" class="px-6 py-4"><?= htmlspecialchars($user['email'] ?: '-') ?></td>
	                    <td data-label="Ações" class="px-6 py-4 text-right space-x-2">
                        <button onclick='editUser(<?= json_encode($user) ?>)' class="text-blue-500 hover:bg-blue-50 p-2 rounded-lg transition-colors">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </button>
                        <?php if($user['id'] != 1): ?>
                        <button onclick="deleteUser(<?= $user['id'] ?>)" class="text-red-500 hover:bg-red-50 p-2 rounded-lg transition-colors">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Usuário -->
<div id="userModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-md transform transition-all">
        <div class="flex items-center justify-between p-6 border-b border-gray-100">
            <h3 id="modalTitle" class="text-xl font-bold text-gray-800">Novo Usuário</h3>
            <button onclick="closeUserModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fa-solid fa-xmark text-2xl"></i>
            </button>
        </div>

        <form id="userForm" class="p-6 space-y-4">
            <input type="hidden" name="id" id="user_id">
            <input type="hidden" name="action" id="user_action" value="create">

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nome de Usuário</label>
                <input type="text" name="username" id="user_username" required class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">E-mail</label>
                <input type="email" name="email" id="user_email" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
            </div>

            <div class="relative">
                <label class="block text-sm font-medium text-gray-700 mb-1">Senha</label>
                <div class="relative">
                    <input type="password" name="password" id="user_password" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none" placeholder="Deixe em branco para manter a atual">
                    <button type="button" onclick="togglePassword('user_password')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                        <i class="fa-solid fa-eye" id="eye_user_password"></i>
                    </button>
                </div>
            </div>

            <div class="relative">
                <label class="block text-sm font-medium text-gray-700 mb-1">Confirmar Senha</label>
                <div class="relative">
                    <input type="password" name="confirm_password" id="user_confirm_password" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none" placeholder="Confirme a senha">
                    <button type="button" onclick="togglePassword('user_confirm_password')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                        <i class="fa-solid fa-eye" id="eye_user_confirm_password"></i>
                    </button>
                </div>
            </div>

            <div class="flex justify-end gap-3 pt-4">
                <button type="button" onclick="closeUserModal()" class="px-6 py-2.5 text-gray-600 font-semibold hover:bg-gray-100 rounded-lg transition-all">Cancelar</button>
                <button type="submit" class="px-8 py-2.5 bg-primary text-white rounded-lg font-bold shadow-lg hover:bg-opacity-90 transition-all">Salvar</button>
            </div>
        </form>
    </div>
</div>

<script>
function togglePassword(id) {
    const input = document.getElementById(id);
    const eye = document.getElementById('eye_' + id);
    if (input.type === 'password') {
        input.type = 'text';
        eye.classList.remove('fa-eye');
        eye.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        eye.classList.remove('fa-eye-slash');
        eye.classList.add('fa-eye');
    }
}

function openUserModal() {
    document.getElementById('user_id').value = '';
    document.getElementById('user_action').value = 'create';
    document.getElementById('user_username').value = '';
    document.getElementById('user_email').value = '';
    document.getElementById('user_password').value = '';
    document.getElementById('user_confirm_password').value = '';
    document.getElementById('user_password').required = true;
    document.getElementById('user_confirm_password').required = true;
    document.getElementById('modalTitle').innerText = 'Novo Usuário';
    document.getElementById('userModal').classList.remove('hidden');
}

function closeUserModal() {
    document.getElementById('userModal').classList.add('hidden');
}

function editUser(user) {
    document.getElementById('user_id').value = user.id;
    document.getElementById('user_action').value = 'update';
    document.getElementById('user_username').value = user.username;
    document.getElementById('user_email').value = user.email;
    document.getElementById('user_password').value = '';
    document.getElementById('user_confirm_password').value = '';
    document.getElementById('user_password').required = false;
    document.getElementById('user_confirm_password').required = false;
    document.getElementById('modalTitle').innerText = 'Editar Usuário';
    document.getElementById('userModal').classList.remove('hidden');
}

function deleteUser(id) {
    if (!confirm('Deseja realmente excluir este usuário?')) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fetch('users.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.ok) location.reload();
            else alert(res.error || 'Erro ao excluir usuário');
        });
}

document.getElementById('userForm').onsubmit = function(e) {
    e.preventDefault();
    const password = document.getElementById('user_password').value;
    const confirm = document.getElementById('user_confirm_password').value;
    if (password !== confirm) {
        alert('As senhas não coincidem!');
        return;
    }
    const fd = new FormData(this);
    fetch('users.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.ok) location.reload();
            else alert(res.error || 'Erro ao salvar usuário');
        });
};
</script>

<?php include __DIR__ . '/footer.php'; ?>
