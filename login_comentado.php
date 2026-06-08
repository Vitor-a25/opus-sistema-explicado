<?php
// ============================================================
// OPUS - login.php
// Página de autenticação do sistema
// ============================================================

require_once 'includes/auth.php'; // Carrega funções de sessão
require_once 'includes/db.php';   // Carrega conexão com banco

// Se o usuário já está logado, redireciona para o painel correto
// sem precisar fazer login novamente
if (isLoggedIn()) {
    $tipo = getTipo();
    // Operador ternário encadeado: admin → admin.php, empresa → empresa.php, outros → usuario.php
    redirect($tipo === 'admin' ? 'admin.php' : ($tipo === 'empresa' ? 'empresa.php' : 'usuario.php'));
}

$erro = ''; // Variável para armazenar mensagem de erro

// Processa o formulário apenas quando enviado via POST (botão "Entrar" clicado)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // trim() remove espaços em branco no início e fim da string
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    // Valida se os campos foram preenchidos
    if (!$email || !$senha) {
        $erro = 'Preencha todos os campos.';
    } else {
        $db = getDB(); // Obtém conexão com o banco

        // Busca o usuário pelo e-mail usando Prepared Statement
        // "?" é um placeholder que previne SQL Injection
        $stmt = $db->prepare('SELECT id, nome, senha, tipo FROM usuario WHERE email = ?');
        $stmt->execute([$email]); // Substitui "?" pelo e-mail
        $user = $stmt->fetch();   // Retorna uma linha ou false

        // Verifica se o usuário existe E se a senha está correta
        // password_verify() compara a senha digitada com o hash no banco
        // (nunca comparar senha diretamente — sempre usar hash)
        if ($user && password_verify($senha, $user['senha'])) {

            // Login bem sucedido — salva dados na sessão
            $_SESSION['usuario_id'] = $user['id'];   // ID para identificar o usuário
            $_SESSION['nome']       = $user['nome'];  // Nome para exibir na tela
            $_SESSION['tipo']       = $user['tipo'];  // Tipo para controle de acesso

            // Se for empresa, busca o ID da empresa vinculada ao usuário
            // Necessário para filtrar dados da empresa nas outras páginas
            if ($user['tipo'] === 'empresa') {
                $s2 = $db->prepare('SELECT id FROM empresa WHERE usuario_id = ?');
                $s2->execute([$user['id']]);
                $emp = $s2->fetch();
                $_SESSION['empresa_id'] = $emp['id'] ?? null; // null se empresa não cadastrada ainda
            }

            // Redireciona para o painel correto conforme o perfil
            redirect($user['tipo'] === 'admin' ? 'admin.php' : ($user['tipo'] === 'empresa' ? 'empresa.php' : 'usuario.php'));

        } else {
            // Mensagem genérica para não revelar qual campo está errado (segurança)
            $erro = 'E-mail ou senha incorretos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | OPUS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css"> <!-- Estilos das páginas de autenticação -->
</head>
<body>
<main class="auth">
  <section class="auth-card">
    <!-- Logo clicável que volta para a home -->
    <a href="index.php" class="brand">OPUS</a>
    <h1>Fazer login</h1>
    <p>Acesse sua conta para buscar serviços, solicitar atendimento ou gerenciar sua empresa.</p>

    <!-- Exibe mensagem de erro se houver -->
    <?php if ($erro): ?>
      <div style="background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.3);color:#f87171;padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;text-align:center;">
        <?= htmlspecialchars($erro) ?> <!-- Escapa o erro para segurança -->
      </div>
    <?php endif; ?>

    <!-- Formulário de login — method POST envia dados de forma segura -->
    <form method="POST">
      <label>E-mail
        <input type="email" name="email" placeholder="Digite seu e-mail" required>
      </label>
      <label>Senha
        <div style="position:relative">
          <!-- Campo de senha com botão para mostrar/ocultar -->
          <input type="password" name="senha" id="senha_login" placeholder="Digite sua senha" required style="padding-right:48px">
          <!-- Botão tipo "button" para não submeter o formulário ao clicar -->
          <button type="button" onclick="toggleSenha('senha_login', this)" style="position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:rgba(255,255,255,.5);cursor:pointer;font-size:18px;padding:4px">👁️</button>
        </div>
      </label>
      <button type="submit">Entrar</button>
    </form>

    <span>Não possui conta? <a href="cadastro.php">Criar conta</a></span>
  </section>
</main>

<script>
// Função para alternar visibilidade da senha
// id = ID do campo de senha | btn = botão que foi clicado
function toggleSenha(id, btn) {
    const el = document.getElementById(id);
    if (el.type === 'password') {
        el.type = 'text';       // Mostra a senha
        btn.textContent = '🙈'; // Ícone de esconder
    } else {
        el.type = 'password';   // Oculta a senha
        btn.textContent = '👁️'; // Ícone de mostrar
    }
}
</script>
</body>
</html>
