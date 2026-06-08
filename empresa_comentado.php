<?php
// ============================================================
// OPUS - empresa.php
// Painel exclusivo das empresas prestadoras de servico
// Abas: Painel | Minha Empresa | Servicos | Funcionarios | Solicitacoes
// Acesso restrito: apenas usuarios do tipo 'empresa'
// ============================================================

require_once 'includes/auth.php'; // Funcoes de sessao e seguranca
require_once 'includes/db.php';   // Conexao com banco de dados

// Protege a pagina: apenas empresa pode acessar
// Se for cliente ou admin, redireciona para login
requireLogin('empresa');

$db     = getDB();
$uid    = $_SESSION['usuario_id'];    // ID do usuario logado
$nome   = $_SESSION['nome'];          // Nome do responsavel
$emp_id = $_SESSION['empresa_id'] ?? null; // ID da empresa (null se ainda nao cadastrou)
$msg    = '';                          // Mensagem de sucesso/erro

// ============================================================
// ACAO: SALVAR DADOS DA EMPRESA (criar ou atualizar perfil)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_empresa') {
    $n    = trim($_POST['nome_emp']  ?? ''); // Nome da empresa
    $cnpj = trim($_POST['cnpj']      ?? '');
    $em   = trim($_POST['email_emp'] ?? '');
    $tel  = trim($_POST['tel_emp']   ?? '');
    $end  = trim($_POST['endereco']  ?? '');
    $cid  = trim($_POST['cidade']    ?? '');
    $est  = trim($_POST['estado']    ?? '');
    $desc = trim($_POST['descricao'] ?? '');

    if (!$n || !$desc) {
        $msg = 'error:Preencha ao menos nome e descricao.';
    } else {
        if ($emp_id) {
            // Atualiza empresa existente
            $db->prepare('UPDATE empresa SET nome=?,cnpj=?,email=?,telefone=?,endereco=?,cidade=?,estado=?,descricao=? WHERE id=?')
               ->execute([$n,$cnpj,$em,$tel,$end,$cid,$est,$desc,$emp_id]);
            $msg = 'success:Perfil atualizado com sucesso!';
        } else {
            // Cria nova empresa vinculada ao usuario logado
            $db->prepare('INSERT INTO empresa (usuario_id,nome,cnpj,email,telefone,endereco,cidade,estado,descricao) VALUES (?,?,?,?,?,?,?,?,?)')
               ->execute([$uid,$n,$cnpj,$em,$tel,$end,$cid,$est,$desc]);
            $emp_id = $db->lastInsertId(); // Pega o ID gerado
            $_SESSION['empresa_id'] = $emp_id; // Salva na sessao para uso imediato
            $msg = 'success:Empresa cadastrada com sucesso!';
        }
    }
}

// ============================================================
// ACAO: SALVAR SERVICO (criar ou editar)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_servico') {
    if (!$emp_id) {
        $msg = 'error:Cadastre sua empresa primeiro.';
    } else {
        $sn  = trim($_POST['nome_srv']    ?? '');
        $sd  = trim($_POST['desc_srv']    ?? '');
        $cat = (int)($_POST['categoria_id'] ?? 0);

        // Converte preco do formato brasileiro (1.234,56) para SQL (1234.56)
        // str_replace remove pontos de milhar e converte virgula em ponto
        $pm  = str_replace(',', '.', str_replace('.', '', $_POST['preco'] ?? ''));
        $sid = (int)($_POST['servico_id'] ?? 0); // ID do servico (0 = novo)

        if (!$sn) {
            $msg = 'error:Informe o nome do servico.';
        } elseif (!$cat) {
            $msg = 'error:Selecione uma categoria para o servico.';
        } elseif ($sid) {
            // Atualiza servico existente (AND empresa_id garante que so edita os proprios)
            $db->prepare('UPDATE servico SET nome=?,descricao=?,categoria_id=?,preco_medio=? WHERE id=? AND empresa_id=?')
               ->execute([$sn,$sd,$cat ?: null,$pm ?: null,$sid,$emp_id]);
            redirect('empresa.php?aba=servicos&ok=Servico+atualizado+com+sucesso');
        } else {
            // Cria novo servico
            $db->prepare('INSERT INTO servico (empresa_id,categoria_id,nome,descricao,preco_medio) VALUES (?,?,?,?,?)')
               ->execute([$emp_id,$cat ?: null,$sn,$sd,$pm ?: null]);
            redirect('empresa.php?aba=servicos&ok=Servico+cadastrado+com+sucesso');
        }
    }
}

// REMOVER SERVICO via URL ?del_srv=ID
if ($_GET['del_srv'] ?? null) {
    // AND empresa_id garante que a empresa so remove seus proprios servicos
    $db->prepare('DELETE FROM servico WHERE id=? AND empresa_id=?')->execute([(int)$_GET['del_srv'],$emp_id]);
    redirect('empresa.php?aba=servicos');
}

// ============================================================
// ACAO: RESPONDER SOLICITACAO
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'responder') {
    $sol_id  = (int)($_POST['solicitacao_id'] ?? 0);
    $resp    = trim($_POST['resposta'] ?? '');
    $status  = $_POST['status'] ?? 'Em andamento';
    // Se status e Concluido, registra a data atual como data de conclusao
    $data_conc = ($status === 'Concluido') ? date('Y-m-d') : null;
    $func_id = (int)($_POST['funcionario_id'] ?? 0); // Funcionario designado (obrigatorio)

    if ($sol_id && $resp && $func_id) {
        // Atualiza a solicitacao com resposta, status, data e funcionario
        $db->prepare('UPDATE solicitacao SET resposta=?,status=?,data_conclusao=?,funcionario_id=? WHERE id=? AND empresa_id=?')
           ->execute([$resp,$status,$data_conc,$func_id,$sol_id,$emp_id]);
        redirect('empresa.php?aba=solicitacoes&ok=Resposta+enviada+com+sucesso');
    } else {
        $msg = 'error:Preencha a resposta e selecione um funcionario.';
    }
}

// ============================================================
// ACAO: SALVAR FUNCIONARIO (criar ou editar)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_func') {
    if ($emp_id) {
        $fn  = trim($_POST['func_nome']  ?? '');
        $ft  = trim($_POST['func_tel']   ?? '');
        $fc  = trim($_POST['func_cargo'] ?? '');
        $fid = (int)($_POST['func_id']   ?? 0); // ID do funcionario (0 = novo)

        if ($fn) {
            if ($fid) {
                // Atualiza funcionario existente
                $db->prepare('UPDATE funcionario SET nome=?,telefone=?,cargo=? WHERE id=? AND empresa_id=?')
                   ->execute([$fn,$ft,$fc,$fid,$emp_id]);
                redirect('empresa.php?aba=funcionarios&ok=Funcionario+atualizado');
            } else {
                // Cadastra novo funcionario
                $db->prepare('INSERT INTO funcionario (empresa_id,nome,telefone,cargo) VALUES (?,?,?,?)')
                   ->execute([$emp_id,$fn,$ft,$fc]);
                redirect('empresa.php?aba=funcionarios&ok=Funcionario+cadastrado');
            }
        }
    }
}

// REMOVER FUNCIONARIO via URL ?del_func=ID
if ($_GET['del_func'] ?? null) {
    $db->prepare('DELETE FROM funcionario WHERE id=? AND empresa_id=?')->execute([(int)$_GET['del_func'],$emp_id]);
    redirect('empresa.php?aba=funcionarios&ok=Funcionario+removido');
}

// ============================================================
// CONFIGURACAO DA ABA ATUAL
// ============================================================
$aba = $_GET['aba'] ?? 'painel'; // Padrao: painel
if (isset($_GET['ok'])) $msg = 'success:' . urldecode($_GET['ok']);

// ============================================================
// CONSULTAS AO BANCO
// ============================================================

// Dados da empresa cadastrada (null se ainda nao cadastrou)
$empresa = null;
if ($emp_id) {
    $e = $db->prepare('SELECT * FROM empresa WHERE id=?');
    $e->execute([$emp_id]);
    $empresa = $e->fetch();
}

// Categorias para o select de cadastro de servico
$cats = $db->query('SELECT * FROM categoria ORDER BY nome')->fetchAll();

// Servicos da empresa com nome da categoria via JOIN
$servicos = [];
if ($emp_id) {
    $s = $db->prepare('SELECT s.*, c.nome as cat_nome FROM servico s
                       LEFT JOIN categoria c ON c.id=s.categoria_id
                       WHERE s.empresa_id=? ORDER BY s.criado_em DESC');
    $s->execute([$emp_id]);
    $servicos = $s->fetchAll();
}

// Todas as solicitacoes recebidas pela empresa
$solicitacoes = [];
if ($emp_id) {
    $s = $db->prepare('SELECT s.*, u.nome as u_nome, u.telefone as u_tel
                       FROM solicitacao s
                       JOIN usuario u ON u.id=s.usuario_id
                       WHERE s.empresa_id=? ORDER BY s.data_solicitacao DESC');
    $s->execute([$emp_id]);
    $solicitacoes = $s->fetchAll();
}

// Contadores para os stat-cards do painel
$total_sols   = count($solicitacoes);
$pendentes    = count(array_filter($solicitacoes, fn($s) => $s['status'] === 'Pendente'));
$em_andamento = count(array_filter($solicitacoes, fn($s) => $s['status'] === 'Em andamento'));
$concluidas   = count(array_filter($solicitacoes, fn($s) => $s['status'] === 'Concluido'));

// Media de avaliacoes recebidas
$media_av = 0;
if ($emp_id) {
    $av = $db->prepare('SELECT AVG(nota) FROM avaliacao WHERE empresa_id=?');
    $av->execute([$emp_id]);
    $media_av = round((float)$av->fetchColumn(), 1); // round() arredonda com 1 casa decimal
}

// Servicos mais solicitados (top 5)
// Conta solicitacoes onde a descricao contem o nome do servico (LIKE)
$top_servicos = [];
if ($emp_id) {
    $ts = $db->prepare('
        SELECT s.nome, COUNT(sol.id) as total
        FROM servico s
        LEFT JOIN solicitacao sol ON sol.empresa_id = s.empresa_id
            AND sol.descricao LIKE CONCAT("%", s.nome, "%")
        WHERE s.empresa_id = ?
        GROUP BY s.id, s.nome
        ORDER BY total DESC
        LIMIT 5
    ');
    $ts->execute([$emp_id]);
    $top_servicos = $ts->fetchAll();
}

// Avaliacoes recebidas (ultimas 10, so visiveis)
$avaliacoes_emp = [];
if ($emp_id) {
    $ae = $db->prepare('
        SELECT a.nota, a.comentario, a.data, u.nome as u_nome
        FROM avaliacao a
        JOIN usuario u ON u.id = a.usuario_id
        WHERE a.empresa_id = ? AND a.moderado = 0
        ORDER BY a.data DESC
        LIMIT 10
    ');
    $ae->execute([$emp_id]);
    $avaliacoes_emp = $ae->fetchAll();
}

// Busca servico para edicao se ?edit_srv=ID estiver na URL
$editSrv = null;
if (isset($_GET['edit_srv']) && $emp_id) {
    $es = $db->prepare('SELECT * FROM servico WHERE id=? AND empresa_id=?');
    $es->execute([(int)$_GET['edit_srv'], $emp_id]);
    $editSrv = $es->fetch();
}

// Lista de funcionarios ativos da empresa
$funcionarios = [];
if ($emp_id) {
    $f = $db->prepare('SELECT * FROM funcionario WHERE empresa_id=? AND ativo=1 ORDER BY nome');
    $f->execute([$emp_id]);
    $funcionarios = $f->fetchAll();
}

// Busca funcionario para edicao se ?edit_func=ID estiver na URL
$editFunc = null;
if (isset($_GET['edit_func']) && $emp_id) {
    $ef = $db->prepare('SELECT * FROM funcionario WHERE id=? AND empresa_id=?');
    $ef->execute([(int)$_GET['edit_func'], $emp_id]);
    $editFunc = $ef->fetch();
}

// Decompoe mensagem no formato "tipo:texto"
[$msgTipo, $msgText] = $msg ? explode(':', $msg, 2) : ['', ''];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Painel Empresa | OPUS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>

<!-- Botao menu mobile -->
<button class="menu-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>

<aside class="sidebar">
  <a href="index.php" class="sidebar-brand" style="text-decoration:none;color:#fff;">OPUS</a>
  <div class="sidebar-user">
    <strong><?= e($nome) ?></strong>
    <!-- Exibe nome da empresa ou aviso de nao cadastrada -->
    <span><?= $empresa ? e($empresa['nome']) : 'Empresa nao cadastrada' ?></span>
    <div class="sidebar-badge empresa">Empresa</div>
  </div>
  <nav class="sidebar-nav">
    <a href="?aba=painel"      class="<?= $aba==='painel'?'active':'' ?>"><span class="icon">📊</span> Painel</a>
    <a href="?aba=perfil"      class="<?= $aba==='perfil'?'active':'' ?>"><span class="icon">🏢</span> Minha Empresa</a>
    <a href="?aba=servicos"    class="<?= $aba==='servicos'?'active':'' ?>"><span class="icon">🛠️</span> Servicos</a>
    <a href="usuario.php"><span class="icon">🔍</span> Buscar Servicos</a>
    <a href="?aba=funcionarios" class="<?= $aba==='funcionarios'?'active':'' ?>"><span class="icon">👷</span> Funcionarios</a>
    <!-- Badge amarelo mostra numero de pendentes se houver -->
    <a href="?aba=solicitacoes" class="<?= $aba==='solicitacoes'?'active':'' ?>"><span class="icon">📩</span> Solicitacoes
      <?php if($pendentes): ?>
        <span style="background:var(--yellow);color:#000;border-radius:999px;padding:1px 8px;font-size:11px;font-weight:700;margin-left:4px"><?= $pendentes ?></span>
      <?php endif; ?>
    </a>
  </nav>
  <div class="sidebar-footer">
    <a href="logout.php">🚪 Sair</a>
  </div>
</aside>

<main class="main">

  <?php if ($msgText): ?>
    <div class="alert alert-<?= $msgTipo === 'success' ? 'success' : 'error' ?>"><?= e($msgText) ?></div>
  <?php endif; ?>

  <!-- Aviso se empresa ainda nao foi cadastrada -->
  <?php if (!$empresa && $aba !== 'perfil'): ?>
    <div class="alert alert-info">⚠️ Voce ainda nao cadastrou sua empresa. <a href="?aba=perfil" style="color:#93c5fd;text-decoration:underline;">Cadastrar agora</a></div>
  <?php endif; ?>

  <!-- ========== ABA: PAINEL ========== -->
  <?php if ($aba === 'painel'): ?>
  <div class="topbar"><div><h1>📊 Painel</h1><p>Resumo das suas atividades</p></div></div>

  <!-- Cards de estatisticas -->
  <div class="stats-row">
    <div class="stat-card"><div class="label">Total de Solicitacoes</div><div class="value"><?= $total_sols ?></div></div>
    <div class="stat-card"><div class="label">Pendentes</div><div class="value" style="color:var(--yellow)"><?= $pendentes ?></div></div>
    <div class="stat-card"><div class="label">Em Andamento</div><div class="value" style="color:var(--blue)"><?= $em_andamento ?></div></div>
    <div class="stat-card"><div class="label">Avaliacao Media</div><div class="value" style="color:#facc15"><?= $media_av ?: '—' ?> <span style="font-size:20px">★</span></div></div>
  </div>

  <!-- Solicitacoes pendentes (ate 5) com botao de responder -->
  <?php $ultsols = array_slice(array_filter($solicitacoes, fn($s)=>$s['status']==='Pendente'), 0, 5); ?>
  <?php if ($ultsols): ?>
  <div class="card">
    <div class="card-header">
      <h2>🔔 Solicitacoes Pendentes</h2>
      <!-- Link para ver todas as solicitacoes -->
      <a href="?aba=solicitacoes" class="btn btn-outline btn-sm">Ver todas</a>
    </div>
    <table>
      <thead><tr><th>Cliente</th><th>Descricao</th><th>Prioridade</th><th>Data</th><th>Acao</th></tr></thead>
      <tbody>
      <?php foreach ($ultsols as $s): ?>
        <tr>
          <td><?= e($s['u_nome']) ?></td>
          <td><?= e(mb_strimwidth($s['descricao'],0,60,'...')) ?></td>
          <!-- Badge de prioridade: Alta=vermelho, Media=azul, Baixa=verde -->
          <td><span class="badge <?= $s['prioridade']==='Alta'?'badge-cancelled':($s['prioridade']==='Media'?'badge-progress':'badge-active') ?>"><?= e($s['prioridade']) ?></span></td>
          <td><?= date('d/m/Y',strtotime($s['data_solicitacao'])) ?></td>
          <!-- Link que abre o modal de resposta na aba de solicitacoes -->
          <td><a href="?aba=solicitacoes&responder=<?= $s['id'] ?>" class="btn btn-primary btn-sm">Responder</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <!-- Cards de servicos mais solicitados e avaliacoes -->
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px">

    <!-- Card: servicos mais solicitados com grafico de barras manual -->
    <div class="card">
      <div class="card-header"><h2>📊 Servicos mais solicitados</h2></div>
      <?php if ($top_servicos && array_sum(array_column($top_servicos, 'total')) > 0): ?>
        <?php $max = max(array_column($top_servicos, 'total')) ?: 1; // Valor maximo para calcular porcentagem ?>
        <div style="padding:8px 0;max-height:280px;overflow-y:auto">
          <?php foreach ($top_servicos as $ts): ?>
          <div style="margin-bottom:14px">
            <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px">
              <span><?= e($ts['nome']) ?></span>
              <span style="color:var(--muted)"><?= $ts['total'] ?> sol.</span>
            </div>
            <!-- Barra de progresso: largura calculada como percentual do maximo -->
            <div style="background:var(--line);border-radius:999px;height:8px;overflow:hidden">
              <div style="background:var(--purple);height:8px;border-radius:999px;width:<?= round(($ts['total'] / $max) * 100) ?>%;transition:width .4s"></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty-state"><div class="icon">📊</div><p>Nenhuma solicitacao registrada ainda.</p></div>
      <?php endif; ?>
    </div>

    <!-- Card: avaliacoes recebidas com scroll -->
    <div class="card">
      <div class="card-header"><h2>⭐ Avaliacoes recebidas</h2></div>
      <?php if ($avaliacoes_emp): ?>
      <!-- max-height + overflow-y:auto = scroll apos 5 linhas -->
      <div style="max-height:280px;overflow-y:auto">
      <table>
        <!-- position:sticky mantem o cabecalho visivel ao scrollar -->
        <thead style="position:sticky;top:0;background:var(--card);z-index:1">
          <tr><th>Cliente</th><th>Nota</th><th>Comentario</th><th>Data</th></tr>
        </thead>
        <tbody>
        <?php foreach ($avaliacoes_emp as $av): ?>
          <tr>
            <td><?= e($av['u_nome']) ?></td>
            <!-- str_repeat repete o caractere N vezes: 4 estrelas cheias + 1 vazia -->
            <td style="color:#facc15;white-space:nowrap"><?= str_repeat('★', $av['nota']) . str_repeat('☆', 5 - $av['nota']) ?></td>
            <td style="color:var(--muted);font-size:13px"><?= e($av['comentario'] ?: '—') ?></td>
            <td style="white-space:nowrap;font-size:12px;color:var(--muted)"><?= date('d/m/Y', strtotime($av['data'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php else: ?>
        <div class="empty-state"><div class="icon">⭐</div><p>Nenhuma avaliacao recebida ainda.</p></div>
      <?php endif; ?>
    </div>

  </div>

  <!-- ========== ABA: MINHA EMPRESA ========== -->
  <?php elseif ($aba === 'perfil'): ?>
  <div class="topbar"><div><h1>🏢 Minha Empresa</h1><p>Gerencie as informacoes da sua empresa</p></div></div>
  <div class="card">
    <form method="POST">
      <input type="hidden" name="acao" value="salvar_empresa">
      <div class="form-grid two">
        <div class="form-group"><label>Nome da empresa *</label><input type="text" name="nome_emp" value="<?= e($empresa['nome'] ?? '') ?>" required></div>
        <!-- ID para a mascara de CNPJ via JavaScript -->
        <div class="form-group"><label>CNPJ</label><input type="text" name="cnpj" id="cnpj_emp" value="<?= e($empresa['cnpj'] ?? '') ?>" placeholder="00.000.000/0001-00" maxlength="18"></div>
        <div class="form-group"><label>E-mail de contato</label><input type="email" name="email_emp" value="<?= e($empresa['email'] ?? '') ?>"></div>
        <div class="form-group"><label>Telefone</label><input type="tel" name="tel_emp" value="<?= e($empresa['telefone'] ?? '') ?>"></div>
        <div class="form-group"><label>Endereco</label><input type="text" name="endereco" value="<?= e($empresa['endereco'] ?? '') ?>"></div>
        <div class="form-group"><label>Cidade</label><input type="text" name="cidade" value="<?= e($empresa['cidade'] ?? '') ?>"></div>
        <div class="form-group"><label>Estado</label><input type="text" name="estado" value="<?= e($empresa['estado'] ?? '') ?>" placeholder="PR"></div>
      </div>
      <div class="form-group" style="margin-top:4px"><label>Descricao da empresa *</label><textarea name="descricao" placeholder="Descreva os servicos e diferenciais da sua empresa..." required><?= e($empresa['descricao'] ?? '') ?></textarea></div>
      <!-- Botao muda de texto conforme criar ou atualizar -->
      <div style="margin-top:16px"><button type="submit" class="btn btn-primary"><?= $empresa ? 'Salvar alteracoes' : 'Cadastrar empresa' ?></button></div>
    </form>
  </div>

  <!-- ========== ABA: SERVICOS ========== -->
  <?php elseif ($aba === 'servicos'): ?>
  <div class="topbar"><div><h1>🛠️ Servicos</h1><p>Adicione e edite seus servicos</p></div></div>
  <div class="card">
    <!-- Formulario reutilizado para criar e editar (modo determinado pelo $editSrv) -->
    <div class="card-header"><h2><?= $editSrv ? 'Editar Servico' : 'Novo Servico' ?></h2></div>
    <form method="POST">
      <input type="hidden" name="acao" value="salvar_servico">
      <!-- Se editando, envia o ID para o PHP identificar qual servico atualizar -->
      <?php if ($editSrv): ?><input type="hidden" name="servico_id" value="<?= $editSrv['id'] ?>"><?php endif; ?>
      <div class="form-grid two">
        <div class="form-group"><label>Nome do servico *</label><input type="text" name="nome_srv" value="<?= e($editSrv['nome'] ?? '') ?>" required></div>
        <div class="form-group"><label>Categoria</label>
          <select name="categoria_id" required>
            <option value="">Selecione uma categoria *</option>
            <?php foreach ($cats as $c): ?>
              <!-- Marca como selected a categoria do servico sendo editado -->
              <option value="<?= $c['id'] ?>" <?= (($editSrv['categoria_id']??0)==$c['id'])?'selected':'' ?>><?= e($c['icone'].' '.$c['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <!-- Campo de preco com mascara de moeda via JavaScript -->
        <div class="form-group"><label>Preco medio (R$)</label><input type="text" name="preco" id="preco" placeholder="0,00" value="<?= $editSrv['preco_medio'] ?? '' ?>"></div>
        <div class="form-group"><label>Descricao</label><input type="text" name="desc_srv" value="<?= e($editSrv['descricao'] ?? '') ?>" placeholder="Breve descricao do servico"></div>
      </div>
      <div style="margin-top:14px;display:flex;gap:10px">
        <button type="submit" class="btn btn-primary"><?= $editSrv ? 'Salvar edicao' : 'Adicionar servico' ?></button>
        <?php if ($editSrv): ?><a href="?aba=servicos" class="btn btn-outline">Cancelar</a><?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Tabela de servicos cadastrados -->
  <div class="card">
    <div class="card-header"><h2>Servicos Cadastrados</h2></div>
    <?php if ($servicos): ?>
    <table>
      <thead><tr><th>Nome</th><th>Categoria</th><th>Preco Medio</th><th>Descricao</th><th>Acoes</th></tr></thead>
      <tbody>
      <?php foreach ($servicos as $sv): ?>
        <tr>
          <td><strong><?= e($sv['nome']) ?></strong></td>
          <td><?= e($sv['cat_nome'] ?? '—') ?></td>
          <!-- number_format formata: 2 casas decimais, virgula, ponto de milhar -->
          <td><?= $sv['preco_medio'] ? 'R$ '.number_format($sv['preco_medio'],2,',','.') : '—' ?></td>
          <td style="color:var(--muted)"><?= e(mb_strimwidth($sv['descricao'],0,60,'...')) ?></td>
          <td>
            <div class="btn-group">
              <!-- ?edit_srv=ID carrega os dados para o formulario acima -->
              <a href="?aba=servicos&edit_srv=<?= $sv['id'] ?>" class="btn btn-outline btn-sm">✏️ Editar</a>
              <a href="?del_srv=<?= $sv['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Remover este servico?')">🗑️</a>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?>
      <div class="empty-state"><div class="icon">🛠️</div><p>Nenhum servico cadastrado ainda.</p></div>
    <?php endif; ?>
  </div>

  <!-- ========== ABA: FUNCIONARIOS ========== -->
  <?php elseif ($aba === 'funcionarios'): ?>
  <div class="topbar"><div><h1>👷 Funcionarios</h1><p>Gerencie os funcionarios da sua empresa</p></div></div>
  <div class="card">
    <div class="card-header"><h2><?= $editFunc ? 'Editar Funcionario' : 'Novo Funcionario' ?></h2></div>
    <form method="POST">
      <input type="hidden" name="acao" value="salvar_func">
      <?php if ($editFunc): ?><input type="hidden" name="func_id" value="<?= $editFunc['id'] ?>"><?php endif; ?>
      <div class="form-grid two">
        <div class="form-group"><label>Nome *</label><input type="text" name="func_nome" value="<?= e($editFunc['nome'] ?? '') ?>" required placeholder="Nome completo"></div>
        <!-- ID func_tel para a mascara de telefone via JavaScript -->
        <div class="form-group"><label>Telefone</label><input type="tel" name="func_tel" id="func_tel" value="<?= e($editFunc['telefone'] ?? '') ?>" placeholder="(44) 99999-9999"></div>
        <div class="form-group"><label>Cargo</label><input type="text" name="func_cargo" value="<?= e($editFunc['cargo'] ?? '') ?>" placeholder="Ex: Tecnico, Eletricista..."></div>
      </div>
      <div style="margin-top:14px;display:flex;gap:10px">
        <button type="submit" class="btn btn-primary"><?= $editFunc ? 'Salvar edicao' : 'Cadastrar funcionario' ?></button>
        <?php if ($editFunc): ?><a href="?aba=funcionarios" class="btn btn-outline">Cancelar</a><?php endif; ?>
      </div>
    </form>
  </div>
  <div class="card">
    <div class="card-header"><h2>Funcionarios Cadastrados</h2></div>
    <?php if ($funcionarios): ?>
    <table>
      <thead><tr><th>Nome</th><th>Cargo</th><th>Telefone</th><th>Acoes</th></tr></thead>
      <tbody>
      <?php foreach ($funcionarios as $f): ?>
        <tr>
          <td><strong><?= e($f['nome']) ?></strong></td>
          <td><?= e($f['cargo'] ?? '—') ?></td>
          <td><?= e($f['telefone'] ?? '—') ?></td>
          <td>
            <div class="btn-group">
              <a href="?aba=funcionarios&edit_func=<?= $f['id'] ?>" class="btn btn-outline btn-sm">✏️ Editar</a>
              <a href="?del_func=<?= $f['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Remover este funcionario?')">🗑️</a>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?>
      <div class="empty-state"><div class="icon">👷</div><p>Nenhum funcionario cadastrado ainda.</p></div>
    <?php endif; ?>
  </div>

  <!-- ========== ABA: SOLICITACOES ========== -->
  <?php elseif ($aba === 'solicitacoes'): ?>
  <div class="topbar"><div><h1>📩 Solicitacoes</h1><p>Responda as solicitacoes dos seus clientes</p></div></div>

  <?php
  // Verifica se ha uma solicitacao para responder (?responder=ID)
  $responder_id = (int)($_GET['responder'] ?? 0);
  $solResp = null;

  if ($responder_id && $emp_id) {
      // Busca a solicitacao com dados do cliente
      // COALESCE retorna o primeiro valor nao-nulo:
      // se o solicitante for empresa, usa endereco da tabela empresa
      // senao usa da tabela usuario
      $sr = $db->prepare('SELECT s.*,u.nome as u_nome,u.telefone as u_tel,
                                 COALESCE(emp_sol.endereco, u.endereco) as u_endereco,
                                 COALESCE(emp_sol.cidade, u.cidade) as u_cidade,
                                 COALESCE(emp_sol.estado, u.estado) as u_estado
                          FROM solicitacao s
                          JOIN usuario u ON u.id=s.usuario_id
                          LEFT JOIN empresa emp_sol ON emp_sol.usuario_id=u.id
                          WHERE s.id=? AND s.empresa_id=?');
      $sr->execute([$responder_id, $emp_id]);
      $solResp = $sr->fetch();
  }
  ?>

  <!-- Tabela de todas as solicitacoes -->
  <div class="card">
    <table>
      <thead><tr><th>Cliente</th><th>Descricao</th><th>Prioridade</th><th>Status</th><th>Data</th><th>Acao</th></tr></thead>
      <tbody>
      <?php if ($solicitacoes): foreach ($solicitacoes as $s): ?>
        <tr>
          <td>
            <strong><?= e($s['u_nome']) ?></strong><br>
            <small style="color:var(--muted)"><?= e($s['u_tel']) ?></small>
          </td>
          <td style="max-width:180px"><?= e(mb_strimwidth($s['descricao'],0,70,'...')) ?></td>
          <td><span class="badge <?= $s['prioridade']==='Alta'?'badge-cancelled':($s['prioridade']==='Media'?'badge-progress':'badge-active') ?>"><?= e($s['prioridade']) ?></span></td>
          <td>
            <?php $sc=['Pendente'=>'badge-pending','Em andamento'=>'badge-progress','Concluido'=>'badge-done','Cancelado'=>'badge-cancelled']; ?>
            <span class="badge <?= $sc[$s['status']]??'' ?>"><?= e($s['status']) ?></span>
          </td>
          <td><?= date('d/m/Y',strtotime($s['data_solicitacao'])) ?></td>
          <!-- Link abre o modal de resposta com ?responder=ID -->
          <td><a href="?aba=solicitacoes&responder=<?= $s['id'] ?>" class="btn btn-primary btn-sm">Responder</a></td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="6"><div class="empty-state"><div class="icon">📭</div><p>Nenhuma solicitacao recebida.</p></div></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Modal de resposta (aparece quando $solResp esta preenchido) -->
  <?php if ($solResp): ?>
  <div class="modal-backdrop open">
    <div class="modal-box">
      <!-- X fecha o modal voltando para a lista de solicitacoes -->
      <button class="modal-close" onclick="window.location='?aba=solicitacoes'">×</button>
      <h2>Responder Solicitacao</h2>

      <!-- Box com dados do cliente/solicitante -->
      <div style="background:rgba(168,85,247,.08);border:1px solid rgba(168,85,247,.2);border-radius:14px;padding:14px;margin-bottom:20px">
        <strong>Cliente:</strong> <?= e($solResp['u_nome']) ?> — <?= e($solResp['u_tel']) ?><br>
        <!-- Endereco so exibe se preenchido -->
        <?php if ($solResp['u_endereco']): ?>
          <strong>Endereco:</strong> <?= e($solResp['u_endereco']) ?><?= $solResp['u_cidade'] ? ', ' . e($solResp['u_cidade']) : '' ?><?= $solResp['u_estado'] ? ' - ' . e($solResp['u_estado']) : '' ?><br>
        <?php endif; ?>
        <strong>Prioridade:</strong> <?= e($solResp['prioridade']) ?><br>
        <strong>Descricao:</strong> <?= e($solResp['descricao']) ?>
      </div>

      <!-- Exibe resposta atual se ja foi respondida antes -->
      <?php if ($solResp['resposta']): ?>
        <div class="alert alert-info">Resposta atual: <?= e($solResp['resposta']) ?></div>
      <?php endif; ?>

      <form method="POST">
        <input type="hidden" name="acao" value="responder">
        <input type="hidden" name="solicitacao_id" value="<?= $solResp['id'] ?>">
        <div class="form-grid">
          <div class="form-group">
            <label>Resposta / Orcamento *</label>
            <!-- value padrao: texto ja preenchido para facilitar -->
            <textarea name="resposta" required><?= e($solResp['resposta'] ?? 'Ola! Recebemos sua solicitacao e ja estamos a caminho.') ?></textarea>
          </div>
          <div class="form-group">
            <label>Atualizar status</label>
            <select name="status">
              <!-- selected="selected" marca o status atual -->
              <option value="Pendente"     <?= $solResp['status']==='Pendente'?'selected':'' ?>>Pendente</option>
              <option value="Em andamento" <?= $solResp['status']==='Em andamento'?'selected':'' ?>>Em andamento</option>
              <option value="Concluido"    <?= $solResp['status']==='Concluido'?'selected':'' ?>>Concluido</option>
              <option value="Cancelado"    <?= $solResp['status']==='Cancelado'?'selected':'' ?>>Cancelado</option>
            </select>
          </div>
          <div class="form-group">
            <label>👷 Funcionario responsavel *</label>
            <?php if ($funcionarios): ?>
            <!-- Select de funcionario: obrigatorio para enviar a resposta -->
            <select name="funcionario_id" required>
              <option value="">Selecione o funcionario...</option>
              <?php foreach ($funcionarios as $f): ?>
                <!-- Marca o funcionario ja designado a essa solicitacao -->
                <option value="<?= $f['id'] ?>" <?= ($solResp['funcionario_id']??0)==$f['id']?'selected':'' ?>>
                  <?= e($f['nome']) ?><?= $f['cargo'] ? ' — '.$f['cargo'] : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php else: ?>
              <!-- Aviso se a empresa nao tem funcionarios cadastrados -->
              <div style="background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.3);border-radius:10px;padding:10px;font-size:13px;color:#f87171;">
                ⚠️ Nenhum funcionario cadastrado. <a href="?aba=funcionarios" style="color:#f87171;text-decoration:underline;">Cadastrar agora</a>
              </div>
            <?php endif; ?>
          </div>
        </div>
        <!-- Botao desabilitado se nao tiver funcionarios (disabled impede o submit) -->
        <div style="margin-top:14px"><button type="submit" class="btn btn-primary"<?= !$funcionarios ? ' disabled' : '' ?>>Enviar resposta</button></div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <?php endif; ?>

</main>

<script>
// ============================================================
// Mascara de preco: converte digitos em formato R$ (1.234,56)
// ============================================================
const precoEl = document.getElementById('preco');
if (precoEl) {
    precoEl.addEventListener('input', function(e) {
        let v = e.target.value.replace(/\D/g, ''); // Remove nao-numeros
        if (v === '') { e.target.value = ''; return; }
        let num = parseInt(v);
        let centavos = String(num % 100).padStart(2, '0');  // Ultimos 2 digitos
        let reais = String(Math.floor(num / 100));           // Resto
        // Adiciona ponto de milhar a cada 3 digitos
        reais = reais.replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
        e.target.value = reais + ',' + centavos;
    });
}

// ============================================================
// Mascara de telefone do funcionario: (44) 99999-9999
// ============================================================
function mascaraTelFunc() {
    const el = document.getElementById('func_tel');
    if (!el) return;
    el.addEventListener('input', function(e) {
        let v = e.target.value.replace(/\D/g, '').substring(0, 11);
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
mascaraTelFunc();

// ============================================================
// Mascara de CNPJ: 00.000.000/0001-00
// ============================================================
const cnpjEmp = document.getElementById('cnpj_emp');
if (cnpjEmp) {
    cnpjEmp.addEventListener('input', function(e) {
        let v = e.target.value.replace(/\D/g, '');
        v = v.replace(/^(\d{2})(\d)/, '$1.$2');
        v = v.replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3');
        v = v.replace(/\.(\d{3})(\d)/, '.$1/$2');
        v = v.replace(/(\d{4})(\d)/, '$1-$2');
        e.target.value = v;
    });
}
</script>
</body>
</html>
