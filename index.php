<?php
// index.php - Landing Page e Detalhe da Notícia (Versão Redesenhada com Recursos Adicionais)

require_once 'functions.php';

session_start(); 

$data = read_data();
if ($data === null) {
    die("<h1>Erro Crítico</h1><p>Não foi possível carregar os dados do site. Verifique as permissões de escrita do arquivo data.json.</p>");
}

// --- Novos Recursos: Sistema de Login de Usuário (Não Admin) ---
$user_logged_in = isset($_SESSION['user_logged_in']) && $_SESSION['user_logged_in'] === true;
$current_user = $user_logged_in ? $_SESSION['username'] : null;

// Processamento de Login/Registro de Usuário
if (isset($_POST['user_action'])) {
    $action = $_POST['user_action'];
    $username = trim($_POST['username']);
    $password = $_POST['password']; // Sem hash para simplicidade (inseguro!)

    if ($action === 'register') {
        if (isset($data['users'][$username])) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Usuário já existe.'];
        } else {
            $data['users'][$username] = ['password' => $password, 'favorites' => []];
            write_data($data);
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Registro realizado com sucesso. Faça login.'];
        }
    } elseif ($action === 'login') {
        if (isset($data['users'][$username]) && $data['users'][$username]['password'] === $password) {
            $_SESSION['user_logged_in'] = true;
            $_SESSION['username'] = $username;
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Login realizado com sucesso!'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Usuário ou senha inválidos.'];
        }
    } elseif ($action === 'logout') {
        unset($_SESSION['user_logged_in'], $_SESSION['username']);
        $_SESSION['message'] = ['type' => 'success', 'text' => 'Logout realizado com sucesso.'];
    }
    header('Location: index.php');
    exit;
}

// --- Sistema de Notícias Favoritas ---
if ($user_logged_in && isset($_POST['favorite_action'])) {
    $article_id = (int)$_POST['article_id'];
    $favorites = &$data['users'][$current_user]['favorites'];
    if ($_POST['favorite_action'] === 'add') {
        if (!in_array($article_id, $favorites)) {
            $favorites[] = $article_id;
        }
    } elseif ($_POST['favorite_action'] === 'remove') {
        $favorites = array_filter($favorites, fn($id) => $id !== $article_id);
    }
    write_data($data);
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// --- Sistema de Pesquisa ---
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Atualiza contagem de buscas mais pesquisadas (simples, armazena no JSON)
if (!empty($search_query)) {
    if (!isset($data['search_counts'])) $data['search_counts'] = [];
    $data['search_counts'][$search_query] = ($data['search_counts'][$search_query] ?? 0) + 1;
    write_data($data);
}

// --- Verifica se o ADMIN está logado na sessão ---
$admin_logged_in = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

// Verifica se um ID de notícia foi passado
$article_id = isset($_GET['id']) ? (int)$_GET['id'] : null;

$is_detail_page = false;
$current_article = null;

if ($article_id) {
    // Página de detalhe da notícia
    foreach ($data['news'] as $article) {
        if ($article['id'] === $article_id) {
            
            $article_status = $article['status'] ?? 'draft';

            // Lógica de visualização de detalhe:
            // 1. Deve ser publicada OU
            // 2. O administrador deve estar logado
            if ($article_status === 'published' || $admin_logged_in) {
                $current_article = $article;
                $is_detail_page = true;
                break;
            } else {
                // Notícia existe, mas é rascunho e o usuário não é admin.
                $current_article = null;
                $is_detail_page = false;
                break;
            }
        }
    }
}

// Notícias para a listagem (ordenadas por data) - APENAS PUBLICADAS
$all_news = get_news($data, false, false); 

// Filtra por busca se houver query
if (!empty($search_query)) {
    $all_news = array_filter($all_news, function($article) use ($search_query) {
        return stripos($article['title'], $search_query) !== false || stripos($article['summary'], $search_query) !== false;
    });
}

// Notícia destaque - APENAS PUBLICADA
$featured_article = get_news($data, true, false);

// Obter categorias únicas para a sidebar (baseado em todas as notícias para persistência)
$categories = array_unique(array_column(get_news($data, false, true), 'category')); 

// --- Sistema de Temperatura (Usa API OpenWeatherMap - Substitua pela chave real) ---
$api_key = 'SUA_CHAVE_OPENWEATHERMAP'; // Obtenha uma chave gratuita em openweathermap.org
$city = 'Sao Paulo,BR'; // Cidade padrão
$weather_data = json_decode(@file_get_contents("https://api.openweathermap.org/data/2.5/weather?q={$city}&appid={$api_key}&units=metric&lang=pt"), true);
$temperature = $weather_data['main']['temp'] ?? 'N/A';
$weather_desc = $weather_data['weather'][0]['description'] ?? 'N/A';

// --- Sistema de Mais Pesquisados (Top 5) ---
$most_searched = isset($data['search_counts']) ? array_slice(array_reverse(array_sort_by_value($data['search_counts'], 'desc')), 0, 5) : [];

// Função auxiliar para ordenar array por valor
function array_sort_by_value($array, $order = 'asc') {
    $order = strtolower($order) === 'desc' ? SORT_DESC : SORT_ASC;
    arsort($array, $order);
    return $array;
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $is_detail_page && $current_article ? htmlspecialchars($current_article['title']) . " - Jornal PHP Nativo" : "Jornal PHP Nativo - Notícias Relevantes"; ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>

    <header class="header">
        <div class="container">
            <a href="./index.php"><div class="logo">Univali<span>News</span></div></a>
            <nav class="nav">
                <a href="index.php">Início</a>
                <!-- <?php foreach ($categories as $cat): ?>
                    <a href="index.php?category=<?php echo urlencode(htmlspecialchars($cat)); ?>"><?php echo htmlspecialchars($cat); ?></a>
                <?php endforeach; ?> -->
                </nav>
            <form class="search-form" method="GET" action="index.php">
                <input type="text" name="search" placeholder="Pesquisar notícias..." value="<?php echo htmlspecialchars($search_query); ?>">
                <button type="submit">🔍</button>
            </form>
            <?php if (!$user_logged_in): ?>
                <span class="login-icon" id="open-login-modal" title="Login/Registro">👤</span>
            <?php else: ?>
                <div class="user-auth-logged-in">
                    Bem-vindo, <strong><?php echo htmlspecialchars($current_user); ?></strong>!
                    <form method="POST" action="index.php" style="display:inline;">
                        <button type="submit" name="user_action" value="logout" class="favorite-btn" style="padding: 6px 14px;">Sair</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <div class="container main-content">
        
        <main class="main-articles">
            <?php display_message('success'); display_message('error'); ?>
            
            <?php if ($is_detail_page && $current_article): ?>
                
                <article class="article-detail">
                    <span class="meta">
                        <?php echo htmlspecialchars($current_article['category']); ?> | 
                        <?php echo date('d/m/Y H:i', strtotime($current_article['date'])); ?>
                    </span>
                    <h1><?php echo htmlspecialchars($current_article['title']); ?></h1>
                    
                    <?php 
                    $status = $current_article['status'] ?? 'draft';
                    if ($status === 'draft'): 
                    ?>
                        <p class="draft-notice">MODO RASCUNHO: Esta notícia não está visível para o público.</p>
                    <?php endif; ?>
                    
                    <?php if (!empty($current_article['image'])): ?>
                        <img src="<?php echo htmlspecialchars($current_article['image']); ?>" alt="<?php echo htmlspecialchars($current_article['title']); ?>">
                    <?php endif; ?>

                    <div class="body">
                        <?php echo sanitize_body($current_article['body']); ?>
                    </div>
                    
                    <?php if ($user_logged_in): ?>
                        <?php $is_favorite = in_array($current_article['id'], $data['users'][$current_user]['favorites'] ?? []); ?>
                        <form method="POST" action="index.php?id=<?php echo $article_id; ?>">
                            <input type="hidden" name="article_id" value="<?php echo $current_article['id']; ?>">
                            <button type="submit" class="favorite-btn" name="favorite_action" value="<?php echo $is_favorite ? 'remove' : 'add'; ?>">
                                <?php echo $is_favorite ? 'Remover dos Favoritos' : 'Adicionar aos Favoritos'; ?> ❤️
                            </button>
                        </form>
                    <?php endif; ?>
                    
                    <a href="index.php">&larr; Voltar para a lista de notícias</a>
                </article>
            
            <?php elseif ($article_id && !$current_article): ?>
                 <div class="article-detail">
                    <h1>404 - Notícia Não Encontrada ou Não Publicada</h1>
                    <p>O artigo que você está procurando não existe ou ainda não foi publicado. <?php if (!$admin_logged_in): ?>Faça login no <a href="admin.php">Admin</a> para visualizar rascunhos.<?php endif; ?></p>
                    <a href="index.php">&larr; Voltar para a página inicial</a>
                </div>

            <?php else: ?>
                
                <?php if ($featured_article): ?>
                    <article class="featured-article">
                        <?php if (!empty($featured_article['image'])): ?>
                            <img src="<?php echo htmlspecialchars($featured_article['image']); ?>" alt="<?php echo htmlspecialchars($featured_article['title']); ?>">
                        <?php else: ?>
                            <div class="placeholder-image"></div>
                        <?php endif; ?>
                        
                        <span class="meta"><?php echo htmlspecialchars($featured_article['category']); ?></span>
                        <h1><?php echo htmlspecialchars($featured_article['title']); ?></h1>
                        <p class="summary"><?php echo htmlspecialchars($featured_article['summary']); ?></p>
                        <a href="index.php?id=<?php echo (int)$featured_article['id']; ?>">Leia a Notícia Completa &rarr;</a>
                    </article>
                <?php endif; ?>

                <h2>Últimas Notícias</h2>
                <div class="article-list-container">
                    <?php 
                    $news_to_list = array_filter($all_news, function($n) use ($featured_article) {
                        return !$featured_article || $n['id'] !== $featured_article['id'];
                    });

                    $filter_category = isset($_GET['category']) ? $_GET['category'] : null;

                    foreach ($news_to_list as $article): 
                        if ($filter_category && $article['category'] !== $filter_category) continue;
                    ?>
                        <div class="article-card">
                            <?php if (!empty($article['image'])): ?>
                                <img src="<?php echo htmlspecialchars($article['image']); ?>" alt="<?php echo htmlspecialchars($article['title']); ?>">
                            <?php else: ?>
                                <div class="placeholder-image"></div>
                            <?php endif; ?>

                            <span class="meta">
                                <?php echo htmlspecialchars($article['category']); ?> | 
                                <?php echo date('d/m/Y', strtotime($article['date'])); ?>
                            </span>
                            <h2><a href="index.php?id=<?php echo (int)$article['id']; ?>"><?php echo htmlspecialchars($article['title']); ?></a></h2>
                            <p class="summary"><?php echo htmlspecialchars($article['summary']); ?></p>
                            <a href="index.php?id=<?php echo (int)$article['id']; ?>">Continuar Lendo &rarr;</a>
                            
                            <?php if ($user_logged_in): ?>
                                <?php $is_favorite = in_array($article['id'], $data['users'][$current_user]['favorites'] ?? []); ?>
                                <form method="POST" action="index.php">
                                    <input type="hidden" name="article_id" value="<?php echo $article['id']; ?>">
                                    <button type="submit" class="favorite-btn" name="favorite_action" value="<?php echo $is_favorite ? 'remove' : 'add'; ?>">
                                        <?php echo $is_favorite ? 'Remover' : 'Favoritar'; ?> ❤️
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <?php if (empty($news_to_list) || (count($news_to_list) === 0 && !$featured_article)): ?>
                        <p>Nenhuma notícia publicada encontrada.</p>
                    <?php endif; ?>
                </div>

            <?php endif; ?>
        </main>
        
        <aside class="sidebar">
            <!-- <div class="widget">
                <h3>Dia de Hoje</h3>
                <p><?php echo date('d/m/Y'); ?></p>
                <p><?php echo ucfirst(strftime('%A')); // Dia da semana ?></p>
            </div> -->

            <!-- <div class="widget">
                <h3>Temperatura Atual</h3>
                <p><?php echo $temperature; ?>°C - <?php echo ucfirst($weather_desc); ?></p>
            </div> -->

            <div class="widget">
                <h3>Mais Pesquisados</h3>
                <ul>
                    <?php foreach ($most_searched as $term => $count): ?>
                        <li><a href="index.php?search=<?php echo urlencode($term); ?>"><?php echo htmlspecialchars($term); ?> (<?php echo $count; ?>)</a></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <h3>Últimas Notícias</h3>
            <ul>
                <?php 
                $latest_count = 0;
                foreach ($all_news as $article): 
                    if ($featured_article && $article['id'] === $featured_article['id']) continue;
                    if ($latest_count >= 5) break;
                    $latest_count++;
                ?>
                    <li>
                        <a href="index.php?id=<?php echo (int)$article['id']; ?>"><?php echo htmlspecialchars($article['title']); ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <h3>Categorias</h3>
            <ul>
                <?php 
                // Usando a lista de categorias extraída de todas as notícias
                foreach ($categories as $cat): 
                ?>
                    <li>
                        <a href="index.php?category=<?php echo urlencode(htmlspecialchars($cat)); ?>"><?php echo htmlspecialchars($cat); ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            
            <?php if ($user_logged_in): ?>
                <h3>Seus Favoritos</h3>
                <ul>
                    <?php 
                    $favorites = $data['users'][$current_user]['favorites'] ?? [];
                    foreach ($favorites as $fav_id): 
                        foreach ($all_news as $article):
                            if ($article['id'] === $fav_id):
                    ?>
                                <li><a href="index.php?id=<?php echo $fav_id; ?>"><?php echo htmlspecialchars($article['title']); ?></a></li>
                    <?php 
                            endif;
                        endforeach;
                    endforeach; 
                    ?>
                </ul>
            <?php endif; ?>
        </aside>

    </div>

    <footer class="footer">
        <div class="container">
            &copy; <?php echo date("Y"); ?> News Todos os direitos reservados.
        </div>
    </footer>
    
    <?php if (!$user_logged_in): ?>
        <div class="modal-overlay" id="login-modal">
            <div class="modal-content">
                <span class="close-modal">&times;</span>
                <h3>Acesso de Usuário</h3>
                <form method="POST" action="index.php">
                    <input type="text" name="username" placeholder="Usuário" required>
                    <input type="password" name="password" placeholder="Senha" required>
                    
                    <div class="modal-actions">
                        <button type="submit" name="user_action" value="login">Entrar</button>
                        <button type="submit" name="user_action" value="register">Registrar</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <script>
        const openModalButton = document.getElementById('open-login-modal');
        const modalOverlay = document.getElementById('login-modal');
        const closeModalButton = document.querySelector('.close-modal');

        if (openModalButton && modalOverlay) {
            // Ação de abrir o modal ao clicar no ícone 👤
            openModalButton.addEventListener('click', () => {
                modalOverlay.classList.add('active');
            });

            // Ação de fechar o modal ao clicar no X
            closeModalButton.addEventListener('click', () => {
                modalOverlay.classList.remove('active');
            });

            // Ação de fechar o modal ao clicar fora da área de conteúdo (no overlay)
            modalOverlay.addEventListener('click', (e) => {
                if (e.target === modalOverlay) {
                    modalOverlay.classList.remove('active');
                }
            });
        }
    </script>

</body>
</html>