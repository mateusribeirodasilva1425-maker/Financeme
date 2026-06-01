<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/database.php';

$db = db();

// ====== BLOCO AJAX ======
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])){
    ob_clean(); // limpa qualquer saída anterior
    header('Content-Type: application/json; charset=utf-8');

    try {
        $action = $_POST['action'];

        if($action === 'create'){
            // Corrigindo para que o ID seja o menor disponível após exclusão de dados
            $db->exec("UPDATE sqlite_sequence SET seq = 0 WHERE name = 'institutions'");
            $st = $db->prepare("INSERT INTO institutions (name) VALUES (?)");
            $st->execute([trim($_POST['name'])]);
            echo json_encode(['ok' => true]);
            exit;

        } elseif($action === 'update'){
            $st = $db->prepare("UPDATE institutions SET name = ? WHERE id = ?");
            $st->execute([trim($_POST['name']), (int)$_POST['id']]);
            echo json_encode(['ok' => true]);
            exit;

        } elseif($action === 'delete'){
            $id = (int)$_POST['id'];

            // Verifica se há lançamentos vinculados
            $st_check = $db->prepare("SELECT COUNT(*) FROM transactions WHERE institution_id = ?");
            $st_check->execute([$id]);
            if ($st_check->fetchColumn() > 0) {
                echo json_encode([
                    'ok' => false,
                    'error' => 'Não é possível remover a instituição. Há lançamentos vinculados.'
                ]);
                exit;
            }

            $st = $db->prepare("DELETE FROM institutions WHERE id = ?");
            $st->execute([$id]);
            echo json_encode(['ok' => true]);
            exit;
        }

    } catch (Throwable $e) {
        echo json_encode(['ok' => false]);
        exit;
    }
}

// ====== BLOCO HTML ======
include __DIR__ . '/header.php';
$items = $db->query("SELECT * FROM institutions ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<div style=" width:100%; margin:0; max-width:none; overflow-x:auto;">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; margin-bottom:15px;">
  <h2 style="font-size: 9em; position: relative; left: -5px; top: -5px;">
  Instiuições
</h2>
    <button id="btnAddInst" style="background:#4CAF50; color:#fff; border:none; padding:10px 18px; border-radius:8px; font-weight:bold; cursor:pointer; transition:0.2s; display: flex; align-items: center; justify-content: center; width: 44px; height: 44px;">
      <i class="fa fa-plus"></i>
    </button>
  </div>

  <table id="instTable" class="table-list" style="width:100%; border-collapse:collapse; background:#fff; box-shadow:0 2px 12px rgba(0,0,0,0.15); animation: fadeTable 0.4s ease;">
    <thead style="background:#4CAF50; color:#fff;">
      <tr>
        <th style="padding:14px; text-align:left; display:none;">ID</th>
        <th style="padding:14px; text-align:left;">Nome</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach($items as $it): ?>
        <tr class="inst-row" data-id="<?= $it['id'] ?>" data-name="<?= htmlspecialchars($it['name'], ENT_QUOTES) ?>">
<td data-label="ID" style="padding:12px; display:none;"><?= $it['id'] ?></td>
	          <td data-label="Nome" style="padding:12px;"><?= htmlspecialchars($it['name']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- Modal Fullscreen -->
<div class="modal-backdrop" id="modalBackdrop">
  <div class="modal" role="dialog" aria-modal="true">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
      <h3 id="modalTitle" style="margin:0; font-size:1.4em;">Adicionar Instituição</h3>
      <span id="closeModal" style="cursor:pointer; font-weight:bold; font-size:22px; transition:0.2s;">✖</span>
    </div>
    <form id="instForm">
      <input type="hidden" id="inst_id">
      <div style="margin-top:12px;">
        <label style="font-weight:bold;">Nome</label><br>
        <input type="text" id="inst_name" required style="width:100%; padding:10px; margin-top:6px; border-radius:6px; border:1px solid #ccc; font-size:1em;">
      </div>
      <div style="margin-top:18px; text-align:right;">
        <button type="button" id="deleteBtn" style="background:#f44336;color:#fff;border:none;padding:8px 14px;border-radius:6px; display:none; cursor:pointer; transition:0.2s;">🗑️ Excluir</button>
        <button type="submit" id="saveBtn" style="background:#4CAF50;color:#fff;border:none;padding:8px 14px;border-radius:6px; cursor:pointer; transition:0.2s;">💾 Salvar</button>
      </div>
    </form>
  </div>
</div>

<style>
.modal-backdrop {
  display:none; position:fixed; top:0; left:0; width:100%; height:100%;
  background:rgba(0,0,0,0.6); justify-content:center; align-items:center; z-index:1000; animation: fadeIn 0.25s;
}
.modal {
  background:#fff; padding:30px;
  width:100% !important; height:100% !important;
  border-radius:0 !important; top:0; left:0;
  box-shadow:none;
  overflow-y:auto;
  transform:none; opacity:1;
}
@keyframes fadeIn { from{opacity:0;} to{opacity:1;} }
@keyframes fadeTable { from{opacity:0; transform:translateY(10px);} to{opacity:1; transform:translateY(0);} }

.inst-row { cursor:pointer; transition:0.2s; }
.inst-row:hover { background:#f1f1f1; }

#btnAddInst:hover, #saveBtn:hover, #deleteBtn:hover, #closeModal:hover { opacity:0.85; }

#instTable { width:100%; }

@media(max-width:600px){
  .modal { width:100%; padding:16px; }
  #btnAddInst { width:100%; margin-top:10px; }
}
</style>

<script>
const modalBackdrop = document.getElementById('modalBackdrop');
const instForm = document.getElementById('instForm');
const deleteBtn = document.getElementById('deleteBtn');

// ===== ABRIR MODAL =====
function setFocus(){
  setTimeout(() => {
    document.getElementById('inst_name').focus();
  }, 100);
}
function openModal(mode, data){
  modalBackdrop.style.display='flex';
  setFocus();
  document.getElementById('modalTitle').innerText = mode==='add' ? 'Adicionar Instituição' : 'Editar Instituição';
  if(mode==='add'){
    document.getElementById('inst_id').value='';
    document.getElementById('inst_name').value='';
    deleteBtn.style.display='none';
  } else {
    document.getElementById('inst_id').value=data.id;
    document.getElementById('inst_name').value=data.name;
    deleteBtn.style.display='inline-block';
  }
}

// ===== FECHAR MODAL =====
function closeModal(){ modalBackdrop.style.display='none'; }

document.getElementById('btnAddInst').addEventListener('click', ()=> openModal('add'));
document.getElementById('closeModal').addEventListener('click', closeModal);

// ===== SALVAR =====
instForm.addEventListener('submit', function(e){
  e.preventDefault();
  const id = document.getElementById('inst_id').value;
  const name = document.getElementById('inst_name').value.trim();
  if(!name) return;
  const action = id ? 'update' : 'create';

  const xhr = new XMLHttpRequest();
  xhr.open('POST','institutions.php',true);
  xhr.onload = function(){
    if (xhr.status === 200) {
      try {
        const res = JSON.parse(xhr.responseText);
        if (res.ok) location.reload();
      } catch(e){}
    }
  };
  const fd = new FormData();
  fd.append('action', action);
  fd.append('id', id);
  fd.append('name', name);
  xhr.send(fd);
});

// ===== EXCLUIR =====
deleteBtn.addEventListener('click', function(){
  const id = document.getElementById('inst_id').value;
  const name = document.getElementById('inst_name').value;
  if(!confirm(`Excluir a instituição "${name}"?`)) return;

  const xhr = new XMLHttpRequest();
  xhr.open('POST','institutions.php',true);
  xhr.onload = function(){
    if (xhr.status === 200) {
      try {
        const res = JSON.parse(xhr.responseText);
        if (res.ok) location.reload();
      } catch(e){}
    }
  };
  const fd = new FormData();
  fd.append('action','delete');
  fd.append('id',id);
  xhr.send(fd);
});

// ===== CLIQUE NA LINHA PARA EDITAR =====
document.querySelectorAll('.inst-row').forEach(row=>{
  row.addEventListener('click',()=>{
    openModal('edit',{id:row.dataset.id,name:row.dataset.name});
  });
});

// ===== INICIALIZA DATATABLES (Solicitação 1.2) =====
$(document).ready(function() {
    $('#instTable').DataTable({
        "paging": false,
        "info": false,
        "searching": false,
        "language": {
            "url": "//cdn.datatables.net/plug-ins/1.13.4/i18n/pt-BR.json"
        }
    });
});
</script>

<?php include __DIR__ . '/footer.php'; // Mantido o footer para fechar o body e html, mas o rodapé FinanceMe será removido no footer.php, conforme solicitação 1.3. ?>
