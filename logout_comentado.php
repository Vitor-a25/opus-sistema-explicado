<?php
// ============================================================
// OPUS - logout.php
// Encerra a sessão do usuário e redireciona para o login
// ============================================================

require_once 'includes/auth.php'; // Carrega funções de sessão

// Destrói TODOS os dados da sessão atual
// Após isso $_SESSION fica vazio e o usuário perde o acesso
session_destroy();

// Redireciona para a página de login
header('Location: login.php');
exit; // Para a execução — essencial após header()
