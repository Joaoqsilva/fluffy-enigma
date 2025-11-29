<?php
// admin.php - Página de Administração de Notícias (CRUD) com LOGIN SIMPLES

require_once 'functions.php';

session_start();

// --- 1. Autenticação e Controle de Acesso (SEM HASH!) ---

$admin_logged_in = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

$data = read_data();
if ($data === null) {
    die("<h1>Erro Crítico</h1><p>Não foi possível carregar os dados do site. Verifique as permissões de escrita do arquivo data.json.</p>");
}
$admin_username_from_json = $data['admin']['user'] ?? DEFAULT_ADMIN_USER;


// Se a tentativa de login foi feita
if (isset($_POST['login']) && !$admin_logged_in) {
    
    $input_user = isset($_POST['username']) ? trim($_POST['username']) : '';
    $input_pass = isset($_POST['password']) ? $_POST['password'] : '';

    // ATENÇÃO: VERIFICAÇÃO DE SENHA EM TEXTO PURO (inseguro, apenas para demonstração)
    if ($input_user === $data['admin']['user'] && $input_pass === $data['admin']['password_raw']) {
        // LOGIN BEM-SUCEDIDO
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['message'] = ['type' => 'success', 'text' => 'Login realizado com sucesso!'];
        header('Location: admin.php'); exit;
    } else {
        // LOGIN FALHOU
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Usuário ou senha inválidos.'];
        header('Location: admin.php'); exit;
    }
}

// Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_unset();
    session_destroy();
    header('Location: admin.php'); exit;
}


// --- 2. Processamento de Ações de CRUD E CATEGORIA ---
if ($admin_logged_in && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    $action = $_POST['action'];

    try {
        if ($action === 'add_category') {
            // AÇÃO: ADICIONAR CATEGORIA SEPARADA
            $new_cat = isset($_POST['new_category_name']) ? trim($_POST['new_category_name']) : '';
            
            if (empty($new_cat)) {
                 throw new Exception("O nome da categoria não pode ser vazio.");
            }
            
            // Verifica se já existe para evitar duplicatas
            $current_categories = array_unique(array_column($data['news'], 'category'));
            if (in_array($new_cat, $current_categories)) {
                 throw new Exception("A categoria '{$new_cat}' já existe.");
            }

            // Cria uma notícia placeholder (rascunho) para persistir a categoria
            $placeholder_article = [
                'id' => $data['next_id']++,
                'title' => "[PLACEHOLDER - {$new_cat}]",
                'summary' => "Categoria placeholder.",
                'body' => "<p>Categoria placeholder.</p>",
                'category' => $new_cat,
                'date' => date('c'),
                'image' => "",
                'featured' => false,
                'status' => 'draft' // Salva como rascunho
            ];
            $data['news'][] = $placeholder_article; 
            
            $_SESSION['message'] = ['type' => 'success', 'text' => "Categoria '{$new_cat}' adicionada com sucesso."];


        } elseif ($action === 'save_draft' || $action === 'publish') {
            
            // Validação e Sanitização de Entrada
            $id          = isset($_POST['article_id']) ? (int)$_POST['article_id'] : 0;
            $title       = isset($_POST['title']) ? trim($_POST['title']) : '';
            $summary     = isset($_POST['summary']) ? trim($_POST['summary']) : '';
            $body        = isset($_POST['body']) ? $_POST['body'] : '';
            $category_new = isset($_POST['category_new']) ? trim($_POST['category_new']) : '';
            $image_url   = isset($_POST['image_url']) ? trim($_POST['image_url']) : '';
            $is_featured = isset($_POST['featured']) && $_POST['featured'] === 'on';

            $category    = isset($_POST['category']) ? trim($_POST['category']) : '';
            
            // Define o status: 'published' se a ação for 'publish', ou 'draft' se for 'save_draft'
            $status = ($action === 'publish') ? 'published' : 'draft';

            // Usa a nova categoria se foi digitada
            if ($category === 'Nova' && !empty($category_new)) {
                $category = $category_new;
            }
            
            if (empty($title) || empty($summary) || empty($body) || empty($category)) {
                throw new Exception("Todos os campos principais são obrigatórios (Título, Resumo, Corpo e Categoria).");
            }

            // Sanitização do corpo (remove scripts, permite tags básicas)
            $clean_body = sanitize_body($body); 
            $date = date('c'); 

            // Trata o destaque (apenas 1 pode ser true)
            if ($is_featured) {
                foreach ($data['news'] as &$n) { 
                    $n['featured'] = false;
                }
                unset($n); 
            }
            
            if ($id === 0) { // CRIAR NOVA NOTÍCIA
                $new_article = [
                    'id' => $data['next_id']++,
                    'title' => $title,
                    'summary' => $summary,
                    'body' => $clean_body,
                    'category' => $category,
                    'date' => $date,
                    'image' => $image_url,
                    'featured' => $is_featured,
                    'status' => $status 
                ];
                $data['news'][] = $new_article; 
                $msg_text = 'Notícia criada com sucesso. Status: ' . $status;

            } else { // EDITAR NOTÍCIA EXISTENTE
                $found = false;
                foreach ($data['news'] as &$n) {
                    if ($n['id'] === $id) {
                        
                        // Garante que o placeholder seja atualizado para uma notícia real se estiver editando
                        if (strpos($n['title'], '[PLACEHOLDER -') !== false) {
                             $n['date'] = $date; 
                        }
                        
                        $n['title'] = $title;
                        $n['summary'] = $summary;
                        $n['body'] = $clean_body;
                        $n['category'] = $category;
                        $n['image'] = $image_url;
                        $n['featured'] = $is_featured;
                        $n['status'] = $status; 

                        $found = true;
                        break;
                    }
                }
                unset($n); 
                if (!$found) throw new Exception("Notícia a editar não encontrada.");
                $msg_text = 'Notícia editada com sucesso. Status: ' . $status;
            }
            
            $_SESSION['message'] = ['type' => 'success', 'text' => $msg_text];


        } elseif ($action === 'delete') {
            $id = isset($_POST['article_id']) ? (int)$_POST['article_id'] : 0;
            if (!$id) throw new Exception("ID da notícia para deletar não fornecido.");

            $data['news'] = array_filter($data['news'], function($n) use ($id) {
                return $n['id'] !== $id;
            });
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Notícia deletada com sucesso!'];
        }

        // SALVA OS DADOS
        if (!write_data($data)) {
            throw new Exception("Erro ao salvar os dados no arquivo JSON (falha no flock?). Verifique as permissões de escrita.");
        }

    } catch (Exception $e) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Erro: ' . $e->getMessage()];
    }

    header('Location: admin.php'); exit;
}

// --- 3. Renderização da Interface ---

// Obtém todas as notícias (incluindo rascunhos) para a listagem do Admin
$all_news = get_news($data, false, true); 

// Se estiver editando, pré-preenche o formulário
$editing_article = null;
if (isset($_GET['edit_id']) && $admin_logged_in) {
    $edit_id = (int)$_GET['edit_id'];
    foreach ($all_news as $article) {
        if ($article['id'] === $edit_id) {
            $editing_article = $article;
            break;
        }
    }
}

// Obtém a lista de categorias para o <select>
$categories = array_unique(array_column($data['news'], 'category'));

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Jornal PHP Nativo</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>

    <header class="header">
        <div class="container">
            <div class="logo">PHP<span>Admin</span></div>
            <nav class="nav">
                <a href="index.php">Ver Site</a>
                <?php if ($admin_logged_in): ?>
                    <a href="admin.php?action=logout">Sair</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <div class="container">
        
        <?php display_message('success'); ?>
        <?php display_message('error'); ?>

        <?php if (!$admin_logged_in): ?>
            
            <div class="login-form">
                <h2>Acesso ao Painel de Administração</h2>
                <form method="POST" action="admin.php">
                    <label for="username">Usuário:</label>
                    <input type="text" id="username" name="username" required value="<?php echo htmlspecialchars($admin_username_from_json); ?>">
                    
                    <label for="password">Senha:</label>
                    <input type="password" id="password" name="password" required>
                    
                    <button type="submit" name="login">Entrar</button>
                    <!-- <p style="margin-top: 15px; font-size: 0.8em;">Usuário: **admin**, Senha: **123**</p> -->
                </form>
            </div>

        <?php else: ?>
            
            <div class="admin-container">
                
                <div class="category-add-form" style="margin-bottom: 40px; padding: 15px; border: 1px solid #ccc;">
                    <h3>➕ Adicionar Nova Categoria</h3>
                    <form method="POST" action="admin.php" style="display: flex; gap: 10px; align-items: flex-end;">
                        <input type="hidden" name="action" value="add_category">
                        <div style="flex-grow: 1;">
                            <label for="new_category_name" style="font-weight: normal; margin-top: 0;">Nome da Categoria:</label>
                            <input type="text" id="new_category_name" name="new_category_name" required placeholder="Ex: Política, Esportes, Local" style="margin-bottom: 0;">
                        </div>
                        <button type="submit" style="white-space: nowrap; padding: 10px 15px;">Adicionar</button>
                    </form>
                </div>
                
                <h2><?php echo $editing_article ? 'Editar Notícia (ID: ' . $editing_article['id'] . ')' : 'Criar Nova Notícia'; ?></h2>
                <p style="color: #E74C3C; font-weight: bold;">AVISO: A senha está em texto simples no arquivo data.json.</p>

                <form class="admin-form" method="POST" action="admin.php">
                    <?php if ($editing_article): ?>
                        <input type="hidden" name="article_id" value="<?php echo (int)$editing_article['id']; ?>">
                    <?php endif; ?>

                    <label for="title">Título:</label>
                    <input type="text" id="title" name="title" required value="<?php echo $editing_article ? htmlspecialchars($editing_article['title']) : ''; ?>">
                    
                    <label for="summary">Resumo (máx. ~200 caracteres):</label>
                    <textarea id="summary" name="summary" required rows="3"><?php echo $editing_article ? htmlspecialchars($editing_article['summary']) : ''; ?></textarea>
                    
                    <label for="body">Corpo da Notícia (HTML limitado: &lt;p&gt;, &lt;b&gt;, &lt;a&gt;, etc.):</label>
                    <textarea id="body" name="body" required rows="10"><?php echo $editing_article ? htmlspecialchars($editing_article['body']) : ''; ?></textarea>
                    
                    <label for="category">Categoria:</label>
                    <select id="category" name="category" required>
                        <option value="">-- Selecione ou Digite uma Categoria --</option>
                        <?php 
                        // Opções existentes
                        foreach ($categories as $cat) {
                            $selected = ($editing_article && $editing_article['category'] === $cat) || ($editing_article && strpos($editing_article['title'], '[PLACEHOLDER -') !== false && $editing_article['category'] === $cat) ? 'selected' : '';
                            echo '<option value="' . htmlspecialchars($cat) . '" ' . $selected . '>' . htmlspecialchars($cat) . '</option>';
                        }
                        ?>
                        <option value="Nova">-- Nova Categoria (digite no campo abaixo) --</option>
                    </select>
                    <input type="text" name="category_new" placeholder="Nova Categoria (opcional)">

                    <label for="image_url">URL da Imagem Opcional (URL externa ou caminho local):</label>
                    <input type="url" id="image_url" name="image_url" value="<?php echo $editing_article ? htmlspecialchars($editing_article['image']) : ''; ?>">

                    <label style="display: flex; align-items: center; gap: 10px; margin-top: 20px;">
                        <input type="checkbox" name="featured" <?php echo $editing_article && $editing_article['featured'] ? 'checked' : ''; ?>>
                        Marcar como Notícia de Destaque
                    </label>
                    
                    <h3 style="margin-top: 30px;">Status</h3>
                    <p>Status atual: <strong><?php echo $editing_article ? htmlspecialchars(ucfirst($editing_article['status'] ?? 'draft')) : 'Novo Rascunho'; ?></strong></p>

                    <div style="display: flex; gap: 10px; margin-top: 15px;">
                        <button type="submit" name="action" value="save_draft" style="background-color: #555; padding: 10px 15px;">
                            💾 Salvar Rascunho
                        </button>
                        <button type="submit" name="action" value="publish" style="background-color: #2ECC71; padding: 10px 15px;">
                            🚀 Publicar Agora
                        </button>
                    </div>
                    <?php if ($editing_article): ?>
                        <a href="admin.php" style="margin-left: 10px; margin-top: 15px; display: inline-block;">Cancelar Edição</a>
                    <?php endif; ?>
                </form>

                <hr style="margin: 40px 0;">

                <div class="article-management">
                    <h3>Notícias Existentes (<?php echo count($all_news); ?>)</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Título</th>
                                <th>Categoria</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($all_news as $article): ?>
                                <tr>
                                    <td><?php echo (int)$article['id']; ?></td>
                                    <td><?php echo htmlspecialchars($article['title']); ?></td>
                                    <td><?php echo htmlspecialchars($article['category']); ?></td>
                                    <td>
                                        <strong style="color: <?php echo ($article['status'] ?? 'draft') === 'published' ? '#2ECC71' : '#E74C3C'; ?>;">
                                            <?php echo htmlspecialchars(ucfirst($article['status'] ?? 'draft')); ?>
                                        </strong>
                                    </td>
                                    <td class="actions">
                                        <a href="index.php?id=<?php echo (int)$article['id']; ?>" target="_blank" style="margin-right: 5px;">
                                            <?php echo (($article['status'] ?? 'draft') === 'published') ? 'Ver Publicado' : '👁️ Ver Rascunho'; ?>
                                        </a> 
                                        |
                                        <a href="admin.php?edit_id=<?php echo (int)$article['id']; ?>">Editar</a>
                                        <form method="POST" action="admin.php" style="display: inline;" onsubmit="return confirm('Tem certeza que deseja DELETAR esta notícia?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="article_id" value="<?php echo (int)$article['id']; ?>">
                                            <button type="submit" style="background: #E74C3C; padding: 5px 8px; font-size: 0.8em;">Deletar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            </div>

        <?php endif; ?>

    </div>

    <footer class="footer">
        <div class="container">
            &copy; <?php echo date("Y"); ?> Jornal PHP Nativo. Painel de Administração.
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const categorySelect = document.getElementById('category');
            const categoryNewInput = document.querySelector('input[name="category_new"]');
            const form = document.querySelector('.admin-form');

            if (form) {
                form.addEventListener('submit', function(e) {
                    if (categorySelect.value === 'Nova' && categoryNewInput.value.trim() !== '') {
                        categorySelect.value = categoryNewInput.value.trim();
                    }
                });
            }
        });
    </script>

</body>
</html>