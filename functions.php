<?php
// functions.php - Funções utilitárias para o site de notícias (COM STATUS, SEM HASH)

// Constantes
define('DATA_FILE', 'data.json');
define('DEFAULT_ADMIN_USER', 'admin');
define('DEFAULT_ADMIN_PASS_RAW', '123'); // Senha padrão sem hash

/**
 * Lê o conteúdo do data.json com travamento (flock).
 * @return array|null Retorna o array de dados ou null em caso de erro.
 */
function read_data() {
    $data = null;
    $file_path = DATA_FILE;

    // Se o arquivo não existe, cria a estrutura inicial
    if (!file_exists($file_path)) {
        
        $initial_data = [
            "admin" => [
                "user" => DEFAULT_ADMIN_USER,
                "password_raw" => DEFAULT_ADMIN_PASS_RAW
            ],
            "news" => [
                [
                    "id" => 1,
                    "title" => "Notícia de Demonstração (Publicada)",
                    "summary" => "Este site usa autenticação básica. O acesso é com admin/123.",
                    "body" => "<p>Corpo da notícia de exemplo.</p>",
                    "category" => "Geral",
                    "date" => date('c'), // Data e hora ISO 8601 atual
                    "image" => "",
                    "featured" => true,
                    "status" => "published" // Adicionado status
                ]
            ],
            "next_id" => 2
        ];
        
        if (file_put_contents($file_path, json_encode($initial_data, JSON_PRETTY_PRINT)) === false) {
            error_log("ERRO: Não foi possível criar o arquivo " . DATA_FILE . ". Verifique as permissões.");
            return null;
        }
    }

    $file = fopen($file_path, 'r');
    if ($file === false) {
        error_log("ERRO: Não foi possível abrir " . DATA_FILE . " para leitura.");
        return null;
    }

    if (flock($file, LOCK_SH)) {
        $content = fread($file, filesize($file_path));
        flock($file, LOCK_UN); 
        $data = json_decode($content, true);
    } else {
        error_log("ERRO: Não foi possível obter bloqueio de leitura em " . DATA_FILE);
    }

    fclose($file);
    return $data;
}

/**
 * Escreve o conteúdo no data.json com travamento exclusivo (flock).
 * @param array $data O array de dados a ser escrito.
 * @return bool True em caso de sucesso, False em caso de falha.
 */
function write_data(array $data) {
    $file_path = DATA_FILE;
    $content = json_encode($data, JSON_PRETTY_PRINT);
    
    $file = fopen($file_path, 'c+'); 
    if ($file === false) {
        error_log("ERRO: Não foi possível abrir " . DATA_FILE . " para escrita.");
        return false;
    }

    if (flock($file, LOCK_EX)) {
        ftruncate($file, 0); 
        rewind($file);      
        fwrite($file, $content);
        flock($file, LOCK_UN); 
        $success = true;
    } else {
        error_log("ERRO: Não foi possível obter bloqueio de escrita em " . DATA_FILE);
        $success = false;
    }

    fclose($file);
    return $success;
}

/**
 * Sanitiza e valida o corpo da notícia (permite tags básicas).
 * @param string $html O HTML a ser sanitizado.
 * @return string O HTML sanitizado.
 */
function sanitize_body($html) {
    $allowed_tags = '<a><b><i><strong><em><p><h1><h2><h3><h4><h5><h6><ul><ol><li><blockquote>';
    $sanitized = strip_tags($html, $allowed_tags);
    return $sanitized;
}

/**
 * Filtra a lista de notícias (ordenada por data, mais recente primeiro).
 * Adiciona filtro de status para a visualização pública.
 * @param array $data O array de dados completo.
 * @param bool $featured_only Se deve retornar apenas a notícia destaque.
 * @param bool $include_drafts Se deve incluir rascunhos (usado apenas no Admin).
 * @return array A lista filtrada de notícias.
 */
function get_news($data, $featured_only = false, $include_drafts = false) {
    if (!isset($data['news'])) {
        return [];
    }
    
    $news = $data['news'];

    // Filtra notícias publicadas, a menos que seja solicitado o rascunho (Admin)
    if (!$include_drafts) {
        $news = array_filter($news, function($article) {
            // Se o status não existir, assume-se "draft" (invisível)
            return ($article['status'] ?? 'draft') === 'published'; 
        });
    }

    if ($featured_only) {
        foreach ($news as $article) {
            if (isset($article['featured']) && $article['featured']) {
                return $article;
            }
        }
        return null;
    }
    
    // Ordena por data (mais recente primeiro)
    usort($news, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
    
    return $news;
}

/**
 * Exibe mensagens de feedback (sucesso/erro).
 * @param string $type 'success' ou 'error'.
 */
function display_message($type) {
    if (isset($_SESSION['message']) && $_SESSION['message']['type'] === $type) {
        echo '<div class="message ' . htmlspecialchars($type) . '">' . htmlspecialchars($_SESSION['message']['text']) . '</div>';
        unset($_SESSION['message']); 
    }
}

