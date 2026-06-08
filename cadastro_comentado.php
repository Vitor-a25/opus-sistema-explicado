<?php
// ============================================================
// OPUS - cadastro.php
// Pagina de cadastro de novos usuarios (clientes e empresas)
// Permite escolher o tipo de conta e preencher os dados
// ============================================================

require_once 'includes/auth.php'; // Funcoes de sessao
require_once 'includes/db.php';   // Conexao com banco

// Se ja estiver logado, redireciona para o painel
if (isLoggedIn()) redirect('usuario.php');

$erro    = ''; // Mensagem de erro para exibir no formulario
$sucesso = ''; // Flag: true quando cadastro e concluido com sucesso
$tipo    = $_GET['tipo'] ?? ''; // Tipo vindo da URL: 'cliente' ou 'empresa'

// Processa apenas quando o formulario for enviado via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo    = $_POST['tipo'] ?? '';
    $nome    = trim($_POST['nome']     ?? ''); // trim() remove espacos desnecessarios
    $email   = trim($_POST['email']    ?? '');
    $tel     = trim($_POST['telefone'] ?? '');
    $senha   = $_POST['senha']         ?? '';
    $confirm = $_POST['confirm']       ?? ''; // Campo de confirmacao de senha

    // Validacoes em cadeia (para na primeira que falhar)
    if (!$nome || !$email || !$senha) {
        $erro = 'Preencha todos os campos obrigatorios.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        // filter_var valida o formato do e-mail (ex: nome@dominio.com)
        $erro = 'E-mail invalido.';

    } elseif (strlen($senha) < 8) {
        // strlen() conta os caracteres da string
        $erro = 'A senha deve ter no minimo 8 caracteres.';

    } elseif (!preg_match('/[A-Z]/', $senha)) {
        // preg_match() verifica se a senha contem pelo menos uma letra maiuscula
        $erro = 'A senha deve conter ao menos uma letra maiuscula.';

    } elseif (!preg_match('/[a-z]/', $senha)) {
        $erro = 'A senha deve conter ao menos uma letra minuscula.';

    } elseif (!preg_match('/[0-9]/', $senha)) {
        $erro = 'A senha deve conter ao menos um numero.';

    } elseif (!preg_match('/[\W_]/', $senha)) {
        // \W = qualquer caracter especial como @, #, !, $
        $erro = 'A senha deve conter ao menos um caractere especial.';

    } elseif ($senha !== $confirm) {
        $erro = 'As senhas nao coincidem.';

    } else {
        $db = getDB();

        // Verifica se o e-mail ja esta cadastrado
        $chk = $db->prepare('SELECT id FROM usuario WHERE email = ?');
        $chk->execute([$email]);

        if ($chk->fetch()) {
            $erro = 'Este e-mail ja esta cadastrado.';
        } else {
            // password_hash() cria hash seguro da senha com bcrypt
            // NUNCA salvar senha em texto puro no banco!
            $hash   = password_hash($senha, PASSWORD_DEFAULT);
            $tipoDB = ($tipo === 'empresa') ? 'empresa' : 'cliente';

            // Dados de endereco preenchidos pelo ViaCEP via JavaScript
            $end = trim($_POST['endereco'] ?? '');
            $cid = trim($_POST['cidade']   ?? '');
            $est = trim($_POST['estado']   ?? '');

            // Insere usuario no banco com Prepared Statement (previne SQL Injection)
            $ins = $db->prepare('INSERT INTO usuario (nome, email, senha, telefone, endereco, cidade, estado, tipo) VALUES (?,?,?,?,?,?,?,?)');
            $ins->execute([$nome, $email, $hash, $tel, $end, $cid, $est, $tipoDB]);
            $uid = $db->lastInsertId(); // ID gerado automaticamente pelo banco

            // Se for empresa, insere tambem na tabela empresa
            if ($tipoDB === 'empresa') {
                $nome_emp = trim($_POST['nome_emp']     ?? '');
                $cnpj     = trim($_POST['cnpj']         ?? '');
                $end_emp  = trim($_POST['endereco_emp'] ?? '');
                $cid_emp  = trim($_POST['cidade_emp']   ?? '');
                $est_emp  = trim($_POST['estado_emp']   ?? '');
                $desc     = trim($_POST['descricao']    ?? '');

                $db->prepare('INSERT INTO empresa (usuario_id, nome, cnpj, email, telefone, endereco, cidade, estado, descricao) VALUES (?,?,?,?,?,?,?,?,?)')
                   ->execute([$uid, $nome_emp, $cnpj, $email, $tel, $end_emp, $cid_emp, $est_emp, $desc]);
            }

            $sucesso = true; // Aciona tela de sucesso
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cadastro | OPUS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
<style>
  /* Grid de 2 colunas para escolha do tipo de cadastro */
  .tipo-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:10px}
  /* Card clicavel de selecao de tipo */
  .tipo-card{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:32px 20px;border-radius:22px;border:2px solid rgba(255,255,255,.15);background:rgba(255,255,255,.07);text-decoration:none;color:#fff;transition:.3s;cursor:pointer}
  .tipo-card:hover{border-color:#a855f7;background:rgba(168,85,247,.15);transform:translateY(-4px)}
  .back-link{display:inline-flex;align-items:center;gap:6px;color:rgba(255,255,255,.5);font-size:13px;margin-bottom:18px;text-decoration:none}
  .back-link:hover{color:#fff}
  /* Wrapper para campo de senha com botao de mostrar/ocultar */
  .senha-wrap{position:relative}
  .senha-wrap input{padding-right:48px}
  .senha-toggle{position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:rgba(255,255,255,.5);cursor:pointer;font-size:18px;padding:4px}
  /* Requisitos de senha: vermelho por padrao, verde quando atendido */
  .requisitos{display:grid;gap:4px;margin-top:10px;padding-left:4px}
  .requisito{font-size:12px;color:#ef4444;transition:color .3s;line-height:1.6}
  .requisito.ok{color:#22c55e} /* Classe adicionada via JS quando requisito e atendido */
  .cep-loading{font-size:12px;color:rgba(255,255,255,.4);margin-top:4px;min-height:16px}
</style>
</head>
<body>
<main class="auth">

  <!-- Tela de sucesso apos cadastro concluido -->
  <?php if ($sucesso): ?>
  <section class="auth-card">
    <a href="index.php" class="brand">OPUS</a>
    <div style="text-align:center;padding:20px 0">
      <div style="font-size:56px;margin-bottom:16px">🎉</div>
      <h1 style="margin-bottom:10px">Conta criada!</h1>
      <p>Seu cadastro foi realizado com sucesso. Faca login para acessar a plataforma.</p>
      <a href="login.php" style="display:inline-block;margin-top:28px;padding:15px 36px;border-radius:999px;background:linear-gradient(135deg,#a855f7,#7c3aed);color:#fff;font-weight:700;font-size:16px;">Fazer login</a>
    </div>
  </section>

  <!-- Tela inicial: escolha do tipo de conta -->
  <?php elseif (!$tipo): ?>
  <section class="auth-card large">
    <a href="index.php" class="brand">OPUS</a>
    <h1>Criar conta</h1>
    <p>Como voce quer se cadastrar na plataforma?</p>
    <!-- Links com ?tipo=... definem qual formulario mostrar -->
    <div class="tipo-grid">
      <a href="?tipo=cliente" class="tipo-card">
        <span style="font-size:42px">🙋</span>
        <strong>Sou Cliente</strong>
        <span style="font-size:12px;color:rgba(255,255,255,.6);text-align:center">Quero buscar servicos e contratar empresas</span>
      </a>
      <a href="?tipo=empresa" class="tipo-card">
        <span style="font-size:42px">🏢</span>
        <strong>Sou Empresa</strong>
        <span style="font-size:12px;color:rgba(255,255,255,.6);text-align:center">Quero divulgar meus servicos e atender clientes</span>
      </a>
    </div>
    <span style="margin-top:28px">Ja possui conta? <a href="login.php">Entrar</a></span>
  </section>

  <!-- Formulario do cliente -->
  <?php elseif ($tipo === 'cliente'): ?>
  <section class="auth-card large">
    <a href="index.php" class="brand">OPUS</a>
    <a href="cadastro.php" class="back-link">← Voltar</a>
    <h1>Cadastro de Cliente</h1>

    <?php if ($erro): ?>
      <div style="background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.3);color:#f87171;padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;text-align:center;"><?= e($erro) ?></div>
    <?php endif; ?>

    <form method="POST">
      <!-- Campo oculto que identifica o tipo para o PHP -->
      <input type="hidden" name="tipo" value="cliente">
      <div class="two">
        <!-- value preserva o que foi digitado em caso de erro de validacao -->
        <label>Nome completo *<input type="text" name="nome" placeholder="Seu nome" required value="<?= e($_POST['nome'] ?? '') ?>"></label>
        <label>Telefone<input type="tel" name="telefone" id="tel_cliente" placeholder="(44) 99999-9999" value="<?= e($_POST['telefone'] ?? '') ?>"></label>
      </div>
      <label>E-mail *<input type="email" name="email" placeholder="Digite seu e-mail" required value="<?= e($_POST['email'] ?? '') ?>"></label>
      <label>Senha *
        <div class="senha-wrap">
          <input type="password" name="senha" id="senha_cliente" placeholder="Crie uma senha" required>
          <button type="button" class="senha-toggle" onclick="toggleSenha('senha_cliente', this)">👁️</button>
        </div>
        <!-- Itens ficam verdes via JavaScript conforme requisitos sao atendidos -->
        <div class="requisitos">
          <div class="requisito" id="rc_tam">Minimo 8 caracteres</div>
          <div class="requisito" id="rc_mai">Letra maiuscula (A-Z)</div>
          <div class="requisito" id="rc_min">Letra minuscula (a-z)</div>
          <div class="requisito" id="rc_num">Um numero (0-9)</div>
          <div class="requisito" id="rc_esp">Um caractere especial (@, #, !, $...)</div>
        </div>
      </label>
      <label>Confirmar senha *
        <div class="senha-wrap">
          <input type="password" name="confirm" id="confirm_cliente" placeholder="Repita a senha" required>
          <button type="button" class="senha-toggle" onclick="toggleSenha('confirm_cliente', this)">👁️</button>
        </div>
      </label>

      <!-- Endereco com busca automatica pelo CEP via API ViaCEP -->
      <p style="font-size:12px;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:1px;margin:8px 0 4px">Endereco</p>
      <div class="two" style="align-items:start">
        <label>CEP
          <input type="text" name="cep_cliente" id="cep_cliente" placeholder="00000-000" maxlength="9">
          <div class="cep-loading" id="cep_status_cliente"></div> <!-- Exibe status da busca -->
        </label>
        <label>Numero<input type="text" name="numero_cliente" id="numero_cliente" placeholder="Ex: 123"></label>
      </div>
      <label>Endereco<input type="text" name="endereco" id="endereco_cliente" placeholder="Preenchido automaticamente pelo CEP"></label>
      <div class="two">
        <label>Cidade<input type="text" name="cidade" id="cidade_cliente" placeholder="Preenchida pelo CEP"></label>
        <label>Estado<input type="text" name="estado" id="estado_cliente" placeholder="PR" maxlength="2"></label>
      </div>
      <button type="submit">Criar conta</button>
    </form>
    <span>Ja possui conta? <a href="login.php">Entrar</a></span>
  </section>

  <!-- Formulario da empresa -->
  <?php elseif ($tipo === 'empresa'): ?>
  <section class="auth-card large">
    <a href="index.php" class="brand">OPUS</a>
    <a href="cadastro.php" class="back-link">← Voltar</a>
    <h1>Cadastro de Empresa</h1>

    <?php if ($erro): ?>
      <div style="background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.3);color:#f87171;padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;text-align:center;"><?= e($erro) ?></div>
    <?php endif; ?>

    <form method="POST">
      <input type="hidden" name="tipo" value="empresa">

      <!-- Secao 1: Dados de acesso (credenciais de login) -->
      <p style="font-size:12px;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:1px;margin-bottom:4px">Dados de acesso</p>
      <div class="two">
        <label>Nome do responsavel *<input type="text" name="nome" placeholder="Seu nome completo" required value="<?= e($_POST['nome'] ?? '') ?>"></label>
        <label>Telefone *<input type="tel" name="telefone" id="tel_empresa" placeholder="(44) 99999-9999" required value="<?= e($_POST['telefone'] ?? '') ?>"></label>
      </div>
      <label>E-mail *<input type="email" name="email" placeholder="E-mail para login e contato" required value="<?= e($_POST['email'] ?? '') ?>"></label>
      <label>Senha *
        <div class="senha-wrap">
          <input type="password" name="senha" id="senha_empresa" placeholder="Crie uma senha" required>
          <button type="button" class="senha-toggle" onclick="toggleSenha('senha_empresa', this)">👁️</button>
        </div>
        <div class="requisitos">
          <div class="requisito" id="re_tam">Minimo 8 caracteres</div>
          <div class="requisito" id="re_mai">Letra maiuscula (A-Z)</div>
          <div class="requisito" id="re_min">Letra minuscula (a-z)</div>
          <div class="requisito" id="re_num">Um numero (0-9)</div>
          <div class="requisito" id="re_esp">Um caractere especial (@, #, !, $...)</div>
        </div>
      </label>
      <label>Confirmar senha *
        <div class="senha-wrap">
          <input type="password" name="confirm" id="confirm_empresa" placeholder="Repita a senha" required>
          <button type="button" class="senha-toggle" onclick="toggleSenha('confirm_empresa', this)">👁️</button>
        </div>
      </label>

      <!-- Secao 2: Dados da empresa -->
      <p style="font-size:12px;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:1px;margin:8px 0 4px">Dados da empresa</p>
      <div class="two">
        <label>Nome da empresa *<input type="text" name="nome_emp" placeholder="Nome fantasia" required value="<?= e($_POST['nome_emp'] ?? '') ?>"></label>
        <label>CNPJ<input type="text" name="cnpj" id="cnpj" placeholder="00.000.000/0001-00" maxlength="18" value="<?= e($_POST['cnpj'] ?? '') ?>"></label>
      </div>
      <label>Descricao dos servicos *
        <textarea name="descricao" placeholder="Descreva o que sua empresa oferece..." required style="width:100%;padding:14px;border-radius:16px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.1);color:#fff;outline:0;min-height:90px;font-family:inherit;font-size:14px"><?= e($_POST['descricao'] ?? '') ?></textarea>
      </label>

      <!-- Secao 3: Endereco com ViaCEP -->
      <p style="font-size:12px;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:1px;margin:8px 0 4px">Endereco</p>
      <div class="two" style="align-items:start">
        <label>CEP<input type="text" name="cep" id="cep" placeholder="00000-000" maxlength="9"><div class="cep-loading" id="cep_status"></div></label>
        <label>Numero<input type="text" name="numero" id="numero" placeholder="Ex: 123"></label>
      </div>
      <label>Endereco<input type="text" name="endereco_emp" id="endereco" placeholder="Preenchido automaticamente pelo CEP"></label>
      <div class="two">
        <label>Cidade<input type="text" name="cidade_emp" id="cidade" placeholder="Preenchida pelo CEP"></label>
        <label>Estado<input type="text" name="estado_emp" id="estado" placeholder="PR" maxlength="2"></label>
      </div>
      <button type="submit">Cadastrar empresa</button>
    </form>
    <span>Ja possui conta? <a href="login.php">Entrar</a></span>
  </section>

  <?php endif; ?>

</main>

<script>
// Mostra/oculta a senha ao clicar no botao de olho
function toggleSenha(id, btn) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.type === 'password') {
        el.type = 'text';       // Mostra a senha
        btn.textContent = '🙈';
    } else {
        el.type = 'password';   // Oculta a senha
        btn.textContent = '👁️';
    }
}

// Mascara de telefone: formata como (44) 99999-9999
function mascaraTel(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', function(e) {
        let v = e.target.value.replace(/\D/g, '').substring(0, 11); // Remove nao-digitos
        if (v.length <= 10) {
            v = v.replace(/^(\d{2})(\d)/, '($1) $2');
            v = v.replace(/(\d{4})(\d)/, '$1-$2');
        } else {
            v = v.replace(/^(\d{2})(\d)/, '($1) $2');
            v = v.replace(/(\d{5})(\d)/, '$1-$2');
        }
        e.target.value = v;
    });
}
mascaraTel('tel_cliente');
mascaraTel('tel_empresa');

// Mascara de CNPJ: 00.000.000/0001-00
const cnpjEl = document.getElementById('cnpj');
if (cnpjEl) {
    cnpjEl.addEventListener('input', function(e) {
        let v = e.target.value.replace(/\D/g, '');
        v = v.replace(/^(\d{2})(\d)/, '$1.$2');
        v = v.replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3');
        v = v.replace(/\.(\d{3})(\d)/, '.$1/$2');
        v = v.replace(/(\d{4})(\d)/, '$1-$2');
        e.target.value = v;
    });
}

// Validacao visual dos requisitos de senha em tempo real
// Adiciona/remove classe "ok" (verde) conforme cada requisito e atendido
function validarSenha(inputId, prefixo) {
    const el = document.getElementById(inputId);
    if (!el) return;
    el.addEventListener('input', function() {
        const v = el.value;
        const checks = {
            tam: v.length >= 8,        // Tamanho minimo de 8 caracteres
            mai: /[A-Z]/.test(v),      // Contem maiuscula
            min: /[a-z]/.test(v),      // Contem minuscula
            num: /[0-9]/.test(v),      // Contem numero
            esp: /[\W_]/.test(v)       // Contem caractere especial
        };
        Object.keys(checks).forEach(k => {
            const item = document.getElementById(prefixo + '_' + k);
            if (!item) return;
            item.classList.toggle('ok', checks[k]); // Adiciona/remove 'ok'
        });
    });
}
validarSenha('senha_cliente', 'rc'); // rc = prefixo dos requisitos do cliente
validarSenha('senha_empresa', 're'); // re = prefixo dos requisitos da empresa

// Busca de endereco pelo CEP usando API ViaCEP (gratuita)
// Preenche rua, cidade e estado automaticamente
function setupCEP(cepId, numId, endId, cidId, estId, statusId) {
    const cepEl = document.getElementById(cepId);
    if (!cepEl) return;
    cepEl.addEventListener('input', function(e) {
        // Aplica mascara 00000-000
        let v = e.target.value.replace(/\D/g, '').substring(0, 8);
        v = v.replace(/^(\d{5})(\d)/, '$1-$2');
        e.target.value = v;
        const status = document.getElementById(statusId);
        if (v.replace(/\D/g, '').length === 8) { // Busca apenas com CEP completo
            status.textContent = '🔍 Buscando endereco...';
            // fetch() faz requisicao HTTP assincrona para a API externa
            fetch('https://viacep.com.br/ws/' + v.replace(/\D/g, '') + '/json/')
                .then(r => r.json()) // Converte resposta JSON
                .then(d => {
                    if (!d.erro) {
                        const num = document.getElementById(numId).value;
                        // Monta endereco com logradouro + bairro + numero
                        document.getElementById(endId).value = d.logradouro + (d.bairro ? ', ' + d.bairro : '') + (num ? ', ' + num : '');
                        document.getElementById(cidId).value = d.localidade; // Cidade
                        document.getElementById(estId).value = d.uf;         // Estado (ex: PR)
                        status.textContent = '✅ Endereco encontrado!';
                        status.style.color = '#22c55e';
                        document.getElementById(numId).focus(); // Foca no campo numero
                    } else {
                        status.textContent = '❌ CEP nao encontrado.';
                        status.style.color = '#ef4444';
                    }
                })
                .catch(() => {
                    status.textContent = '❌ Erro ao buscar CEP.';
                    status.style.color = '#ef4444';
                });
        } else {
            status.textContent = ''; // Limpa status enquanto digita
        }
    });
}
// Configura o CEP para cliente e empresa com seus respectivos IDs de campos
setupCEP('cep_cliente', 'numero_cliente', 'endereco_cliente', 'cidade_cliente', 'estado_cliente', 'cep_status_cliente');
setupCEP('cep', 'numero', 'endereco', 'cidade', 'estado', 'cep_status');
</script>
</body>
</html>
