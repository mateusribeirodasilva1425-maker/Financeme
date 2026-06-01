<?php
session_start();
require __DIR__ . '/auth.php';
require_once __DIR__ . '/database.php';
$db = db();

$uid = $_SESSION['user_id'] ?? 0;
if (!$uid) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>false,'error'=>'Acesso não autorizado.']);
    exit;
}

// ==============================
// API / AJAX
// ==============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];
    try {
        switch ($action) {
            // ==================== CATEGORIAS ====================
            case 'create_category':
                $name = trim($_POST['name'] ?? '');
                $type = ($_POST['type'] === 'receita') ? 'receita' : 'despesa';
                if (!$name) throw new Exception('Nome da categoria é obrigatório.');
                $stmt = $db->prepare("INSERT INTO categories (name, type) VALUES (?, ?)");
                $stmt->execute([$name, $type]);
                echo json_encode(['ok' => true, 'id' => $db->lastInsertId()]);
                break;

            case 'update_category':
                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['name'] ?? '');
                $type = ($_POST['type'] === 'receita') ? 'receita' : 'despesa';
                if (!$name) throw new Exception('Nome da categoria é obrigatório.');
                if (!$id) throw new Exception('ID da categoria inválido.');
                $stmt = $db->prepare("UPDATE categories SET name=?, type=? WHERE id=?");
                $stmt->execute([$name, $type, $id]);
                echo json_encode(['ok' => true]);
                break;

            case 'delete_category':
                $id = (int)($_POST['id'] ?? 0);
                if (!$id) throw new Exception('ID da categoria inválido.');

                // Verifica subcategorias vinculadas
                $stmt = $db->prepare("SELECT COUNT(*) FROM subcategories WHERE category_id = ?");
                $stmt->execute([$id]);
                $count = $stmt->fetchColumn();
                if ($count > 0) throw new Exception("Não é possível excluir esta categoria. Há $count subcategorias vinculadas.");

                // Verifica lançamentos vinculados
                $stmt = $db->prepare("SELECT COUNT(*) FROM transactions WHERE category_id = ?");
                $stmt->execute([$id]);
                $used = $stmt->fetchColumn();
                if ($used > 0) throw new Exception("Não é possível excluir esta categoria. Há $used lançamentos vinculados a ela.");

                $stmt = $db->prepare("DELETE FROM categories WHERE id=?");
                $stmt->execute([$id]);
                echo json_encode(['ok' => true]);
                break;

            // ==================== SUBCATEGORIAS ====================
            case 'create_subcategory':
            case 'update_subcategory':
                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['name'] ?? '');
                $category_id = (int)($_POST['category_id'] ?? 0);
                if (!$name) throw new Exception('Nome da subcategoria é obrigatório.');
                if (!$category_id) throw new Exception('A subcategoria deve estar vinculada a uma categoria.');

                if ($action==='create_subcategory') {
                    $stmt = $db->prepare("INSERT INTO subcategories (category_id, name) VALUES (?,?)");
                    $stmt->execute([$category_id,$name]);
                    echo json_encode(['ok' => true, 'id' => $db->lastInsertId()]);
                } else {
                    if (!$id) throw new Exception('ID da subcategoria inválido.');
                    $stmt = $db->prepare("UPDATE subcategories SET name=?, category_id=? WHERE id=?");
                    $stmt->execute([$name,$category_id,$id]);
                    echo json_encode(['ok'=>true]);
                }
                break;

            case 'delete_subcategory':
                $id = (int)($_POST['id'] ?? 0);
                if (!$id) throw new Exception('ID da subcategoria inválido.');

                // Verifica lançamentos vinculados
                $stmt = $db->prepare("SELECT COUNT(*) FROM transactions WHERE subcategory_id = ?");
                $stmt->execute([$id]);
                $used = $stmt->fetchColumn();
                if ($used > 0) throw new Exception("Não é possível excluir esta subcategoria. Há $used lançamentos vinculados a ela.");

                $stmt = $db->prepare("DELETE FROM subcategories WHERE id=?");
                $stmt->execute([$id]);
                echo json_encode(['ok' => true]);
                break;

            default: throw new Exception('Ação desconhecida.');
        }
    } catch (Exception $e) {
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ==============================
// HTML / VISUALIZAÇÃO
// ==============================
$all_categories = $db->query("SELECT id, name, type FROM categories WHERE name NOT LIKE 'Transf. entre Contas%' ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_ASSOC);
$all_subcategories = $db->query("SELECT id, category_id, name FROM subcategories ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/header.php';
?>
<h2 style="font-size: 9em; position: relative; left: -5px; top: -3px;">
  Categorias
</h2>

	<div class="container">
	    <div class="card" style="max-width: 100%; margin: 20px auto; padding: 20px;">
	        
	<div class="tabs-container" style="display: flex; gap: 10px; margin-bottom: 20px; margin-left: 60px;">
	            <button class="btn tab active" data-type="despesa" style="background:#b11623; color: white;"><i class="fa-solid fa-arrow-down"></i> Despesa</button>
	            <button class="btn tab" data-type="receita" style="background:#ccc; color: #333;"><i class="fa-solid fa-arrow-up"></i> Receita</button>
	        </div>
	        
        <div class="content" style="display:flex;gap:20px;flex-wrap:wrap;">
            <div class="panel-box" style="flex:1;min-width:350px;border:1px solid #e4e4e4;border-radius:8px;padding:15px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                    <strong>Categorias (<span id="currentTypeLabel">Despesa</span>)</strong>
	<button class="icon-btn" id="btnAddCategoryLeft" title="Nova Categoria" style="color:#3da36b; font-size: 1.5em; cursor: pointer;">
	                        <i class="fa-solid fa-circle-plus"></i>
	                    </button>
	                </div>
		                <input id="searchCat" class="input" placeholder="Pesquisar categorias..." style="margin-bottom:10px; width: 100%; min-width: 250px;">
	                <div id="catsList" class="list-container" style="max-height:400px; overflow-y:auto;"></div>
	            </div>
	            
            <div class="panel-box" style="flex:1;min-width:350px;border:1px solid #e4e4e4;border-radius:8px;padding:15px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                    <strong>Subcategorias (<span id="selectedCatName">Selecione uma Categoria</span>)</strong>
	<button class="icon-btn" id="btnAddSubRight" title="Nova Subcategoria" disabled style="color:#3da36b; font-size: 1.5em; cursor: pointer;">
	                        <i class="fa-solid fa-circle-plus"></i>
	                    </button>
	                </div>
		                <input id="searchSub" class="input" placeholder="Pesquisar subcategorias..." disabled style="margin-bottom:10px; width: 100%; min-width: 250px;">
	                <div id="subsList" class="list-container" style="max-height:400px; overflow-y:auto;color:#777;">Selecione uma categoria à esquerda para ver e adicionar subcategorias.</div>
		    </div>
	</div>
	    </div>
	</div>

<div id="innerModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.3);align-items:center;justify-content:center;z-index:2000;">
  <div class="panel" style="background:#fff;border-radius:10px;padding:20px;width:90%;max-width:400px;box-shadow:0 4px 15px rgba(0,0,0,0.3);display:flex;flex-direction:column;gap:10px;">
    <strong id="modalTitle"></strong>
    <input type="text" id="modalInput" placeholder="Nome" style="width:100%;padding:8px;border-radius:6px;border:1px solid #ccc;box-sizing:border-box;">
    <div class="actions" style="display:flex;justify-content:flex-end;gap:10px;margin-top:10px;">
      <button class="btn small" id="modalCancel" style="background:#ccc;color:#333;">Cancelar</button>
      <button class="btn small" id="modalSave" style="background:#3da36b;">Salvar</button>
    </div>
  </div>
</div>

<script>
const ALL_CATEGORIES = <?= json_encode($all_categories) ?>;
const ALL_SUBCATEGORIES = <?= json_encode($all_subcategories) ?>;

document.addEventListener('DOMContentLoaded',()=>{
const tabs=document.querySelectorAll('.tab');
const catsList=document.getElementById('catsList');
const subsList=document.getElementById('subsList');
const searchCat=document.getElementById('searchCat');
const searchSub=document.getElementById('searchSub');
const btnAddCategoryLeft=document.getElementById('btnAddCategoryLeft');
const btnAddSubRight=document.getElementById('btnAddSubRight');
const currentTypeLabel=document.getElementById('currentTypeLabel');
const selectedCatName=document.getElementById('selectedCatName');
const innerModal=document.getElementById('innerModal');
const modalTitle=document.getElementById('modalTitle');
const modalInput=document.getElementById('modalInput');
const modalCancel=document.getElementById('modalCancel');
const modalSave=document.getElementById('modalSave');

let currentType='despesa';
let categories=[];
let subcategories=[];
let selectedCategoryId = null; // Variável para rastrear a categoria selecionada

// Função auxiliar para mostrar notificações
function showNotification(message, isError = false) {
    // Implementação simples de notificação (pode ser melhorada com CSS)
    alert(message);
}

	let selectedCat=null; 
	let currentEdit={type:'',id:null,category_id:null}; 
	let lastSelectedCatId=localStorage.getItem('lastSelectedCatId') || null; 
	
	async function ajaxPost(action,data={}) { 
	    const form=new FormData(); 
	    form.append('action',action); 
	    for(const k in data) form.append(k,data[k]); 
	    const resp=await fetch('categories.php',{method:'POST',body:form}); 
	    return resp.json(); 
	} 
	
	function loadCategories(){ 
	    categories=ALL_CATEGORIES.filter(c=>c.type===currentType).map(c => ({...c, id: parseInt(c.id)})); 
	    renderCats(); 
	} 
	
	function renderCats(){ 
	    selectedCat=null; 
	    selectedCatName.textContent='Selecione uma Categoria'; 
	    btnAddSubRight.disabled=true; 
	    searchSub.disabled=true; 
	    subsList.innerHTML='Selecione uma categoria à esquerda para ver e adicionar subcategorias.'; 
	    
	    let q=searchCat.value.toLowerCase(); 
	    let f=categories.filter(c=>c.name.toLowerCase().includes(q)); 
	    
	    catsList.innerHTML=f.map(c=>{
	        const color = c.type === 'receita' ? '#4CAF50' : '#b11623';
	        const selectedClass = (selectedCat && selectedCat.id == c.id) ? 'selected' : '';
	        
	        return `
	            <div class="list-item ${selectedClass}" data-id="${c.id}" style="cursor:pointer; display:flex; justify-content:space-between; align-items:center; padding: 8px 10px; border-bottom: 1px solid #eee;">
	                <div class="left" style="display:flex; align-items:center; flex-grow: 1;">
	                    <i class="fa-solid fa-tag" style="color: ${color}; margin-right: 10px;"></i>
	                    <span class="name" data-id="${c.id}" data-name="${c.name}">${c.name}</span>
	                </div>
	                <div class="actions" style="display:flex; gap: 5px;">
	                    <button class="icon-btn edit-cat" data-id="${c.id}" data-name="${c.name}" data-type="${c.type}" title="Editar"><i class="fa-solid fa-pen-to-square"></i></button>
	                    <button class="icon-btn delete-cat" data-id="${c.id}" data-name="${c.name}" title="Excluir"><i class="fa-solid fa-trash-can" style="color:#b11623;"></i></button>
	                </div>
	            </div>
	        `;
	    }).join(''); 
	    
	    // Adicionar listeners para seleção e ações
	    catsList.querySelectorAll('.list-item').forEach(itemEl => {
	        itemEl.addEventListener('click', function() {
	            const id = parseInt(this.dataset.id);
	            selectCategory(id);
	        });
	    });
	    catsList.querySelectorAll('.edit-cat').forEach(btn => {
	        btn.addEventListener('click', function(e) {
	            e.stopPropagation();
	            editCategory(parseInt(this.dataset.id), this.dataset.name, this.dataset.type);
	        });
	    });
	    catsList.querySelectorAll('.delete-cat').forEach(btn => {
	        btn.addEventListener('click', function(e) {
	            e.stopPropagation();
	            deleteCategory(parseInt(this.dataset.id));
	        });
	    });
	    
	    // Restaurar a categoria selecionada se houver
	    if(lastSelectedCatId){ 
	        let cat=categories.find(c=>c.id==lastSelectedCatId); 
	        if(cat) selectCategory(lastSelectedCatId); 
	    } 
	} 
	
	function selectCategory(id){ 
	    document.querySelectorAll('.list-item').forEach(el=>el.classList.remove('selected')); 
	    selectedCat=categories.find(c=>c.id==id); 
	    if(selectedCat){ 
	        document.querySelector(`.list-item[data-id="${id}"]`).classList.add('selected'); 
	        selectedCatName.textContent=selectedCat.name; 
	        btnAddSubRight.disabled=false; 
	        searchSub.disabled=false; 
	        lastSelectedCatId=id; 
	        localStorage.setItem('lastSelectedCatId', id); 
	        loadSubcategories(); 
	    } 
	} 
	
	function loadSubcategories(){ 
	    subcategories=ALL_SUBCATEGORIES.filter(s=>s.category_id==selectedCat.id).map(s => ({...s, id: parseInt(s.id), category_id: parseInt(s.category_id)})); 
	    renderSubs(); 
	} 
	
	function renderSubs(){ 
	    let q=searchSub.value.toLowerCase(); 
	    let f=subcategories.filter(s=>s.name.toLowerCase().includes(q)); 
	    
	    if(f.length===0 && q===''){ 
	        subsList.innerHTML='<div style="padding:10px;color:#777;">Nenhuma subcategoria cadastrada.</div>'; 
	        return; 
	    } 
	    
	    subsList.innerHTML=f.map(s=>`
	        <div class="list-item" style="display:flex; justify-content:space-between; align-items:center; padding: 8px 10px; border-bottom: 1px solid #eee;">
	            <div class="left" style="display:flex; align-items:center; flex-grow: 1;">
	                <i class="fa-solid fa-tag" style="margin-right: 12px; color: #999; font-size: 17px; width: 16px; text-align: center;"></i>
	                <span class="name" style="color: #555; font-size: 14px;">${s.name}</span>
	            </div>
	            <div class="actions" style="display:flex; gap: 5px;">
	                <button class="icon-btn edit-sub" data-id="${s.id}" data-name="${s.name}" title="Editar"><i class="fa-solid fa-pen-to-square"></i></button>
	                <button class="icon-btn delete-sub" data-id="${s.id}" data-name="${s.name}" title="Excluir"><i class="fa-solid fa-trash-can" style="color:#b11623;"></i></button>
	            </div>
	        </div>
	    `).join(''); 
	    
	    // Adicionar listeners para ações
	    subsList.querySelectorAll('.edit-sub').forEach(btn => {
	        btn.addEventListener('click', function(e) {
	            e.stopPropagation();
	            editSubcategory(parseInt(this.dataset.id), this.dataset.name, selectedCat.id);
	        });
	    });
	    subsList.querySelectorAll('.delete-sub').forEach(btn => {
	        btn.addEventListener('click', function(e) {
	            e.stopPropagation();
	            deleteSubcategory(parseInt(this.dataset.id));
	        });
	    });
	} 
	
tabs.forEach(t=>t.addEventListener('click',()=>{ 
		    tabs.forEach(x=>{
		        x.classList.remove('active');
		        x.style.background = '#ccc';
		        x.style.color = '#333';
		    }); 
		    t.classList.add('active'); 
		    currentType=t.dataset.type; 
		    currentTypeLabel.textContent=currentType.charAt(0).toUpperCase()+currentType.slice(1); 
		    searchCat.value=''; 
		    searchSub.value=''; 
		    
		    // Limpar seleção ao trocar de aba
		    selectedCat = null;
		    lastSelectedCatId = null;
		    localStorage.removeItem('lastSelectedCatId');
		    selectedCatName.textContent='Selecione uma Categoria'; 
		    btnAddSubRight.disabled=true; 
		    searchSub.disabled=true; 
		    subsList.innerHTML='Selecione uma categoria à esquerda para ver e adicionar subcategorias.';
		    
		    // Aplica a cor correta ao botão ativo
		    if (currentType === 'despesa') {
		        t.style.background = '#b11623';
		        t.style.color = 'white';
		    } else {
		        t.style.background = '#4CAF50';
		        t.style.color = 'white';
		    }
		    
		    loadCategories(); 
		})); 

	
	searchCat.addEventListener('input',renderCats); 
	searchSub.addEventListener('input',renderSubs); 
	
	btnAddCategoryLeft.addEventListener('click',()=>{ 
	    modalTitle.textContent=`Adicionar Categoria (${currentType.charAt(0).toUpperCase()+currentType.slice(1)})`; 
	    modalInput.value=''; 
	    currentEdit={type:'category',id:null}; 
	    innerModal.style.display='flex'; 
	    modalInput.focus(); 
	}); 
	
	window.editCategory=function(id,name,type){ 
	    modalTitle.textContent=`Editar Categoria (${type.charAt(0).toUpperCase()+type.slice(1)})`; 
	    modalInput.value=name; 
	    currentEdit={type:'category',id:id}; 
	    innerModal.style.display='flex'; 
	    modalInput.focus(); 
	} 
	
	window.deleteCategory=async function(id){ 
	    if(!confirm('Tem certeza que deseja excluir esta categoria?')) return; 
	    const r=await ajaxPost('delete_category',{id}); 
	    if(r.ok){
	        alert('Categoria excluída com sucesso.'); 
	        ALL_CATEGORIES = ALL_CATEGORIES.filter(c => c.id != id); 
	        loadCategories(); 
	        if(selectedCat && selectedCat.id == id) {
	            selectedCat = null;
	            lastSelectedCatId = null;
	            localStorage.removeItem('lastSelectedCatId');
	            selectedCatName.textContent='Selecione uma Categoria'; 
	            btnAddSubRight.disabled=true; 
	            searchSub.disabled=true; 
	            subsList.innerHTML='Selecione uma categoria à esquerda para ver e adicionar subcategorias.';
	        }
	    } else alert(r.error); 
	} 
	
	btnAddSubRight.addEventListener('click',()=>{ 
	    if(!selectedCat){alert('Selecione uma categoria primeiro.');return;} 
	    modalTitle.textContent=`Adicionar Subcategoria (${selectedCat.name})`; 
	    modalInput.value=''; 
	    currentEdit={type:'subcategory',id:null,category_id:selectedCat.id}; 
	    innerModal.style.display='flex'; 
	    modalInput.focus(); 
	}); 
	
	window.editSubcategory=function(id,name,category_id){ 
	    modalTitle.textContent='Editar Subcategoria'; 
	    modalInput.value=name; 
	    currentEdit={type:'subcategory',id,category_id}; 
	    innerModal.style.display='flex'; 
	    modalInput.focus(); 
	} 
	
	window.deleteSubcategory=async function(id){ 
	    if(!confirm('Tem certeza que deseja excluir esta subcategoria?')) return; 
	    const r=await ajaxPost('delete_subcategory',{id}); 
	    if(r.ok){
	        alert('Subcategoria excluída com sucesso.'); 
	        ALL_SUBCATEGORIES = ALL_SUBCATEGORIES.filter(s => s.id != id); 
	        loadSubcategories();
	    } else alert(r.error); 
	} 
	
	modalCancel.addEventListener('click',()=>innerModal.style.display='none'); 
	
	modalSave.addEventListener('click',async()=>{ 
	    const name=modalInput.value.trim(); 
	    if(!name){alert('O nome é obrigatório.');return;} 
	    
	    let action='',data={name}; 
	    
	    if(currentEdit.type==='category'){ 
	        data.type=currentType; 
	        if(currentEdit.id){
	            action='update_category';
	            data.id=currentEdit.id;
	        } else {
	            action='create_category';
	        }
	    } else if(currentEdit.type==='subcategory'){ 
	        data.category_id=currentEdit.category_id; 
	        if(currentEdit.id){
	            action='update_subcategory';
	            data.id=currentEdit.id;
	        } else {
	            action='create_subcategory';
	        }
	    } 
	    
	    const r=await ajaxPost(action,data); 
	    
	    if(r.ok){ 
	        innerModal.style.display='none'; 
	        
	        if(currentEdit.type === 'category'){ 
	            if(r.id) { 
	                ALL_CATEGORIES.push({id: r.id, name: name, type: currentType}); 
	            } else { 
	                let cat = ALL_CATEGORIES.find(c => c.id == currentEdit.id); 
	                if(cat) cat.name = name; 
	            } 
	            loadCategories(); 
	        } else if(currentEdit.type === 'subcategory'){ 
	            if(r.id) { 
	                ALL_SUBCATEGORIES.push({id: r.id, name: name, category_id: currentEdit.category_id}); 
	            } else { 
	                let subcat = ALL_SUBCATEGORIES.find(s => s.id == currentEdit.id); 
	                if(subcat) subcat.name = name; 
	            } 
	            loadSubcategories(); 
	        } 
	        
	        // Manter a seleção visual da categoria
	        if(selectedCat){ 
	            document.querySelectorAll('.list-item').forEach(el=>el.classList.remove('selected')); 
	            let catElement=document.querySelector(`.list-item[data-id="${selectedCat.id}"]`); 
	            if(catElement) catElement.classList.add('selected'); 
	        } 
	    } else alert(r.error); 
	}); 
	
		// Inicialização
		currentType = 'despesa';
		currentTypeLabel.textContent = 'Despesa';
		loadCategories();
	
	});
</script>

<?php include __DIR__ . '/footer.php'; ?>
