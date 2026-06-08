<?php
// ============================================================
// OPUS - includes/auth.php
// Funções de sessão, autenticação e segurança
// Incluído em TODAS as páginas do sistema
// ============================================================

// Inicia a sessão PHP apenas se ainda não foi iniciada.
// A sessão é como uma "memória" do servidor para cada usuário —
// ela guarda dados entre páginas (ex: id, nome, tipo do usuário logado).
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================================
// FUNÇÃO isLoggedIn() — Verifica se o usuário está logado
// Retorna true se estiver logado, false se não estiver
// ============================================================
function isLoggedIn(): bool {
    // Checa se o ID do usuário existe na sessão
    // Se existe, o usuário passou pelo login com sucesso
    return isset($_SESSION['usuario_id']);
}

// ============================================================
// FUNÇÃO getTipo() — Retorna o tipo/perfil do usuário logado
// Retorna: 'cliente', 'empresa' ou 'admin'
// ============================================================
function getTipo(): string {
    // O operador "??" retorna o valor da direita se o da esquerda não existir
    return $_SESSION['tipo'] ?? '';
}

// ============================================================
// FUNÇÃO requireLogin() — Protege páginas privadas
// Redireciona para o login se não estiver autenticado
// $tipo = perfil obrigatório ('admin', 'empresa', 'cliente' ou '' para qualquer)
// ============================================================
function requireLogin(string $tipo = ''): void {
    // Se não estiver logado, redireciona para a página de login
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit; // Sempre usar exit após header() para parar a execução
    }

    // Se foi especificado um tipo e o usuário não é desse tipo, nega acesso
    // Ex: empresa tentando acessar página de admin
    if ($tipo && getTipo() !== $tipo) {
        header('Location: login.php?erro=acesso_negado');
        exit;
    }

    // Chama o backup automático a cada acesso autenticado
    // A função verifica internamente se já fez backup hoje
    fazerBackupAutomatico();
}

// ============================================================
// FUNÇÃO redirect() — Redireciona para outra página
// Centraliza os redirecionamentos do sistema
// ============================================================
function redirect(string $url): void {
    header('Location: ' . $url);
    exit; // Para a execução após o redirect
}

// ============================================================
// FUNÇÃO flash() — Armazena mensagem temporária na sessão
// Usada para passar mensagens entre páginas após redirecionamento
// ============================================================
function flash(string $key, string $msg): void {
    $_SESSION['flash'][$key] = $msg;
}

// ============================================================
// FUNÇÃO getFlash() — Recupera e remove mensagem temporária
// ============================================================
function getFlash(string $key): string {
    $msg = $_SESSION['flash'][$key] ?? '';
    unset($_SESSION['flash'][$key]); // Remove após ler (mensagem de uso único)
    return $msg;
}

// ============================================================
// FUNÇÃO e() — Proteção contra XSS (Cross-Site Scripting)
// DEVE ser usada em TODO texto exibido na tela que vem do banco
// Converte caracteres perigosos: < > " ' & em versões seguras HTML
// Ex: <script> vira &lt;script&gt; (não executa)
// ============================================================
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

// ============================================================
// FUNÇÃO formatStars() — Exibe estrelas de avaliação
// Ex: nota 4 → "★★★★☆"
// ============================================================
function formatStars(int $nota): string {
    return str_repeat('★', $nota) .        // Estrelas preenchidas
           str_repeat('☆', 5 - $nota);    // Estrelas vazias
}
