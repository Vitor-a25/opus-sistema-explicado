<?php
// ============================================================
// OPUS - usuario.php
// Painel do usuario (cliente ou empresa buscando servicos)
// Abas: Buscar Servicos | Minhas Solicitacoes | Avaliar Empresas
// Acessivel por qualquer usuario logado (cliente ou empresa)
// ============================================================

require_once 'includes/auth.php'; // Funcoes de sessao
require_once 'includes/db.php';   // Conexao com banco

// Qualquer usuario logado pode acessar (sem restricao de tipo)
// Empresas acessam para buscar servicos de outras empresas
requireLogin();

$db   = getDB();
$uid  = $_SESSION['usuario_id']; // ID do usuario logado
$nome = $_SESSION['nome'];        // Nome para exibir na sidebar
$msg  = '';                       // Mensagem de sucesso/erro

// ============================================================
// ACAO: SOLICITAR SERVICO
// Executada quando o formulario do modal de empresa e enviado
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'solicitar') {
    $emp_id = (int)($_POST['empresa_id'] ?? 0); // ID da empresa escolhida
    $desc   = trim($_POST['descricao']   ?? ''); // Descricao do servico
    $prior  = $_POST['prioridade']        ?? 'Media'; // Prioridade: Baixa/Media/Alta

    if ($emp_id && $desc) {
        // Insere a solicitacao no banco com status padrao "Pendente"
        $db->prepare('INSERT INTO solicitacao (usuario_id, empresa_id, descricao, prioridade) VALUES (?,?,?,?)')
           ->execute([$uid, $emp_id, $desc, $prior]);
        // Redireciona para as solicitacoes com mensagem de sucesso
        // urlencode converte espacos em "+" para a URL
        redirect('usuario.php?aba=solicitacoes&ok=Solicitacao+enviada+com+sucesso');
    } else {
        $msg = 'error:Preencha todos os campos.';
    }
}

// ============================================================
// ACAO: AVALIAR EMPRESA
// Executada quando o formulario de avaliacao e enviado
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'avaliar') {
    $sol_id = (int)($_POST['solicitacao_id'] ?? 0); // ID da solicitacao avaliada
    $emp_id = (int)($_POST['empresa_id']     ?? 0); // ID da empresa avaliada
    $nota   = (int)($_POST['nota']           ?? 0); // Nota de 1 a 5
    $coment = trim($_POST['comentario']      ?? ''); // Comentario opcional

    if ($sol_id && $emp_id && $nota >= 1 && $nota <= 5) {
        // Verifica se essa solicitacao ja foi avaliada (evita avaliacao dupla)
        $chk = $db->prepare('SELECT id FROM avaliacao WHERE solicitacao_id = ?');
        $chk->execute([$sol_id]);

        if (!$chk->fetch()) {
            // Insere a avaliacao (moderado=0 por padrao = visivel)
            $db->prepare('INSERT INTO avaliacao (usuario_id, empresa_id, solicitacao_id, nota, comentario) VALUES (?,?,?,?,?)')
               ->execute([$uid, $emp_id, $sol_id, $nota, $coment]);
            $msg = 'success:Avaliacao registrada com sucesso!';
        } else {
            $msg = 'error:Esta solicitacao ja foi avaliada.';
        }
    } else {
        $msg = 'error:Selecione uma nota para avaliar.';
    }
}

// ============================================================
// CONFIGURACAO DA ABA ATUAL
// ============================================================
$aba   = $_GET['aba'] ?? 'buscar'; // Padrao: aba de busca de servicos
if (isset($_GET['ok'])) $msg = 'success:' . urldecode($_GET['ok']);
$termo = trim($_GET['q'] ?? ''); // Termo de busca digitado

// ============================================================
// CONSULTA: EMPRESAS (com filtros de busca)
// Monta a query dinamicamente conforme os filtros aplicados
// ============================================================
$sqlEmp = 'SELECT e.*, AVG(a.nota) as media, COUNT(DISTINCT a.id) as total_av
           FROM empresa e
           LEFT JOIN avaliacao a ON a.empresa_id = e.id
           LEFT JOIN servico s ON s.empresa_id = e.id
           LEFT JOIN categoria c ON c.id = s.categoria_id
           WHERE e.ativo = 1';
$params = []; // Array de parametros para o prepared statement

// Adiciona filtro de texto se houver busca
if ($termo) {
    $sqlEmp .= ' AND (e.nome LIKE ? OR e.descricao LIKE ?)';
    $params[] = "%$termo%"; // % = qualquer coisa antes/depois do termo
    $params[] = "%$termo%";
}

// Adiciona filtro de cidade se selecionado
if (!empty($_GET['cidade'])) {
    $sqlEmp .= ' AND e.cidade = ?';
    $params[] = $_GET['cidade'];
}

// Adiciona filtro de categoria se selecionada
if (!empty($_GET['cat'])) {
    $sqlEmp .= ' AND c.id = ?';
    $params[] = (int)$_GET['cat'];
}

// Adiciona filtro de avaliacao minima se selecionado
$sqlEmp .= ' GROUP BY e.id, e.nome, e.cnpj, e.email, e.telefone, e.endereco, e.cidade, e.estado, e.descricao, e.ativo, e.criado_em, e.usuario_id';
if (!empty($_GET['av'])) {
    // HAVING filtra resultados de funcoes de agregacao (como AVG)
    $sqlEmp .= ' HAVING media >= ?';
    $params[] = (float)$_GET['av'];
}
$sqlEmp .= ' ORDER BY media DESC'; // Ordena pelas melhor avaliadas

$stmtEmp = $db->prepare($sqlEmp);
$stmtEmp->execute($params);
$empresas = $stmtEmp->fetchAll();

// Busca categorias para o select de filtro
$cats = $db->query('SELECT * FROM categoria ORDER BY nome')->fetchAll();

// Busca cidades distintas das empresas ativas para o select de cidade
$cidades = $db->query("SELECT DISTINCT cidade FROM empresa WHERE ativo=1 AND cidade != '' ORDER BY cidade")->fetchAll(PDO::FETCH_COLUMN);

// ============================================================
// CONSULTA: EMPRESA SELECIONADA (modal de detalhes)
// Carregada quando ?empresa=ID esta na URL
// ============================================================
$empSel = null;
if (isset($_GET['empresa'])) {
    // Busca dados da empresa com media de avaliacao
    $s = $db->prepare('SELECT e.*, AVG(a.nota) as media, COUNT(DISTINCT a.id) as total_av
                       FROM empresa e
                       LEFT JOIN avaliacao a ON a.empresa_id = e.id
                       WHERE e.id = ?
                       GROUP BY e.id, e.usuario_id, e.nome, e.cnpj, e.email, e.telefone,
                                e.endereco, e.cidade, e.estado, e.descricao, e.ativo, e.criado_em');
    $s->execute([(int)$_GET['empresa']]);
    $empSel = $s->fetch();

    if ($empSel) {
        // Busca servicos ativos da empresa para exibir no modal
        $srvs = $db->prepare('SELECT s.*, c.nome as cat_nome FROM servico s
                              LEFT JOIN categoria c ON c.id = s.categoria_id
                              WHERE s.empresa_id = ? AND s.ativo = 1');
        $srvs->execute([$empSel['id']]);
        $empSel['servicos'] = $srvs->fetchAll(); // Adiciona servicos dentro do array da empresa

        // Busca ultimas 5 avaliacoes visiveis (moderado=0) da empresa
        $avs = $db->prepare('SELECT a.*, u.nome as u_nome FROM avaliacao a
                             JOIN usuario u ON u.id = a.usuario_id
                             WHERE a.empresa_id = ? AND a.moderado = 0
                             ORDER BY a.data DESC LIMIT 5');
        $avs->execute([$empSel['id']]);
        $empSel['avaliacoes'] = $avs->fetchAll();
    }
}

// ============================================================
// CONSULTA: MINHAS SOLICITACOES
// Busca todas as solicitacoes do usuario logado
// ============================================================
$sols = $db->prepare('SELECT s.*, e.nome as emp_nome, e.telefone as emp_tel,
                             f.nome as func_nome, f.telefone as func_tel, f.cargo as func_cargo
                      FROM solicitacao s
                      JOIN empresa e ON e.id = s.empresa_id
                      LEFT JOIN funcionario f ON f.id = s.funcionario_id
                      WHERE s.usuario_id = ?
                      ORDER BY s.data_solicitacao DESC');
$sols->execute([$uid]);
$minhasSols = $sols->fetchAll();

// Calcula totais para os stat-cards
$totalSols  = count($minhasSols);
$concluidas = count(array_filter($minhasSols, fn($s) => $s['status'] === 'Concluido'));
$pendentes  = count(array_filter($minhasSols, fn($s) => $s['status'] === 'Pendente'));

// Conta total de avaliacoes feitas pelo usuario
$avalSt = $db->prepare('SELECT COUNT(*) FROM avaliacao WHERE usuario_id = ?');
$avalSt->execute([$uid]);
$totalAv = $avalSt->fetchColumn();

// ============================================================
// CONSULTA: SOLICITACOES SEM AVALIACAO
// Filtra as concluidas que ainda nao foram avaliadas
// ============================================================
$semAval = array_filter($minhasSols, function($s) use ($db) {
    if ($s['status'] !== 'Concluido') return false; // So concluidas

    // Verifica se ja existe avaliacao para essa solicitacao
    $c = $db->prepare('SELECT id FROM avaliacao WHERE solicitacao_id = ?');
    $c->execute([$s['id']]);
    return !$c->fetch(); // Retorna true se NAO foi avaliada
});

// Decompoe mensagem "tipo:texto" em duas variaveis
[$msgTipo, $msgText] = $msg ? explode(':', $msg, 2) : ['', ''];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Painel do Usuario | OPUS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>

<!-- Botao do menu mobile -->
<button class="menu-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>

<aside class="sidebar">
  <a href="index.php" class="sidebar-brand" style="text-decoration:none;color:#fff;">OPUS</a>
  <div class="sidebar-user">
    <strong><?= e($nome) ?></strong>
    <span>Bem-vindo!</span>
    <!-- Badge muda de cor conforme o tipo: empresa=azul, cliente=roxo -->
    <div class="sidebar-badge <?= getTipo()==='empresa'?'empresa':'' ?>"><?= ucfirst(getTipo()) ?></div>
  </div>
  <nav class="sidebar-nav">
    <a href="?aba=buscar"       class="<?= $aba==='buscar'?'active':'' ?>"><span class="icon">🔍</span> Buscar Servicos</a>
    <a href="?aba=solicitacoes" class="<?= $aba==='solicitacoes'?'active':'' ?>"><span class="icon">📋</span> Minhas Solicitacoes</a>

    <!-- Aba de avaliacoes aparece para todos (cliente e empresa) -->
    <a href="?aba=avaliacoes"   class="<?= $aba==='avaliacoes'?'active':'' ?>"><span class="icon">⭐</span> Avaliar Empresas</a>

    <!-- Link para o painel da empresa (so aparece se for empresa) -->
    <?php if (getTipo() === 'empresa'): ?>
    <a href="empresa.php"><span class="icon">🏢</span> Voltar ao Painel</a>
    <?php endif; ?>
  </nav>
  <div class="sidebar-footer">
    <a href="logout.php">🚪 Sair</a>
  </div>
</aside>

<main class="main">

  <!-- Alerta de sucesso ou erro -->
  <?php if ($msgText): ?>
    <div class="alert alert-<?= $msgTipo === 'success' ? 'success' : 'error' ?>"><?= e($msgText) ?></div>
  <?php endif; ?>

  <!-- Stat-cards com resumo do usuario -->
  <div class="stats-row">
    <div class="stat-card"><div class="label">Total de Solicitacoes</div><div class="value"><?= $totalSols ?></div></div>
    <div class="stat-card"><div class="label">Pendentes</div><div class="value" style="color:var(--yellow)"><?= $pendentes ?></div></div>
    <div class="stat-card"><div class="label">Concluidas</div><div class="value" style="color:var(--green)"><?= $concluidas ?></div></div>
    <div class="stat-card"><div class="label">Avaliacoes feitas</div><div class="value" style="color:var(--purple)"><?= $totalAv ?></div></div>
  </div>

  <!-- ========== ABA: BUSCAR SERVICOS ========== -->
  <?php if ($aba === 'buscar'): ?>
  <div class="topbar">
    <div><h1>🔍 Buscar Servicos</h1><p>Pesquise empresas por nome, cidade ou categoria</p></div>
  </div>

  <!-- Formulario de busca com filtros (metodo GET para manter na URL) -->
  <form method="GET" class="search-bar" style="flex-wrap:wrap;gap:10px">
    <input type="hidden" name="aba" value="buscar"> <!-- Mantem a aba ativa -->
    <button type="submit" class="btn btn-primary">Buscar</button>

    <!-- Filtro de categoria -->
    <select name="cat" style="flex:0 0 180px">
      <option value="">Todas as categorias</option>
      <?php foreach ($cats as $c): ?>
        <!-- selected="selected" marca a opcao que esta filtrada atualmente -->
        <option value="<?= $c['id'] ?>" <?= (($_GET['cat']??'')==$c['id'])?'selected':'' ?>><?= e($c['icone'].' '.$c['nome']) ?></option>
      <?php endforeach; ?>
    </select>

    <!-- Filtro de cidade -->
    <select name="cidade" style="flex:0 0 180px">
      <option value="">Todas as cidades</option>
      <?php foreach ($cidades as $c): ?>
        <option value="<?= e($c) ?>" <?= ($_GET['cidade']??'')===$c?'selected':'' ?>><?= e($c) ?></option>
      <?php endforeach; ?>
    </select>

    <!-- Filtro de avaliacao minima -->
    <select name="av" style="flex:0 0 160px">
      <option value="">Todas as avaliacoes</option>
      <option value="5" <?= ($_GET['av']??'')==='5'?'selected':'' ?>>5 estrelas</option>
      <option value="4" <?= ($_GET['av']??'')==='4'?'selected':'' ?>>4+ estrelas</option>
      <option value="3" <?= ($_GET['av']??'')==='3'?'selected':'' ?>>3+ estrelas</option>
      <option value="2" <?= ($_GET['av']??'')==='2'?'selected':'' ?>>2+ estrelas</option>
      <option value="1" <?= ($_GET['av']??'')==='1'?'selected':'' ?>>1+ estrela</option>
    </select>

    <!-- Campo de texto para busca por nome/descricao -->
    <input type="text" name="q" placeholder="Ex: eletricista, frete, informatica..." value="<?= e($termo) ?>" style="flex:1;min-width:200px">
  </form>

  <!-- Grid de cards de empresas encontradas -->
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px">
    <?php foreach ($empresas as $emp): ?>
    <div style="background:var(--card);border:1px solid var(--line);border-radius:22px;padding:24px;">
      <!-- Avatar com as 2 primeiras letras do nome da empresa -->
      <div style="display:flex;align-items:center;gap:14px;margin-bottom:14px;">
        <div style="width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,var(--purple),var(--purple2));display:grid;place-items:center;font-weight:800;font-size:16px;flex-shrink:0;">
          <?= mb_strtoupper(mb_substr($emp['nome'],0,2)) ?> <!-- mb_ = multibyte (suporta acentos) -->
        </div>
        <div>
          <strong style="display:block"><?= e($emp['nome']) ?></strong>
          <small style="color:var(--muted)"><?= e($emp['cidade'] . ', ' . $emp['estado']) ?></small>
        </div>
      </div>
      <!-- mb_strimwidth corta o texto preservando caracteres multibyte -->
      <p style="color:var(--muted);font-size:13px;margin-bottom:14px;"><?= e(mb_strimwidth($emp['descricao'],0,100,'...')) ?></p>
      <div style="color:#facc15;font-size:14px;margin-bottom:14px;">
        <!-- formatStars converte nota numerica em estrelas simbolicas -->
        <?= $emp['media'] ? formatStars((int)round($emp['media'])) : '☆☆☆☆☆' ?>
        <span style="color:var(--muted);font-size:12px"> <?= $emp['media'] ? number_format($emp['media'],1) : '—' ?> • <?= $emp['total_av'] ?> av.</span>
      </div>
      <!-- Link que abre o modal com ?empresa=ID na URL -->
      <a href="?aba=buscar&empresa=<?= $emp['id'] ?>" class="btn btn-primary" style="width:100%;justify-content:center;">Ver empresa & Solicitar</a>
    </div>
    <?php endforeach; ?>
    <?php if (!$empresas): ?>
      <div class="empty-state" style="grid-column:1/-1"><div class="icon">🔎</div><p>Nenhuma empresa encontrada.</p></div>
    <?php endif; ?>
  </div>

  <!-- ========== ABA: MINHAS SOLICITACOES ========== -->
  <?php elseif ($aba === 'solicitacoes'): ?>
  <div class="topbar"><div><h1>📋 Minhas Solicitacoes</h1><p>Acompanhe o status dos seus pedidos</p></div></div>
  <div class="card">
    <?php if ($minhasSols): ?>
    <table>
      <thead><tr><th>Empresa</th><th>Descricao</th><th>Prioridade</th><th>Status</th><th>Data</th><th>Resposta</th></tr></thead>
      <tbody>
      <?php foreach ($minhasSols as $s): ?>
        <tr>
          <td>
            <?= e($s['emp_nome']) ?>
            <!-- Exibe telefone da empresa se disponivel -->
            <?php if ($s['emp_tel']): ?>
              <br><small style="color:var(--muted)"><?= e($s['emp_tel']) ?></small>
            <?php endif; ?>
          </td>
          <td style="max-width:200px"><?= e(mb_strimwidth($s['descricao'],0,80,'...')) ?></td>
          <td><?= e($s['prioridade']) ?></td>
          <td>
            <!-- Array de mapeamento: status -> classe CSS do badge -->
            <?php $sc = ['Pendente'=>'badge-pending','Em andamento'=>'badge-progress','Concluido'=>'badge-done','Cancelado'=>'badge-cancelled']; ?>
            <span class="badge <?= $sc[$s['status']] ?? '' ?>"><?= e($s['status']) ?></span>
          </td>
          <td style="white-space:nowrap"><?= date('d/m/Y', strtotime($s['data_solicitacao'])) ?></td>
          <td style="color:var(--muted);font-size:13px;max-width:180px">
            <!-- Mostra resposta ou "Aguardando" se ainda nao respondido -->
            <?= $s['resposta'] ? e(mb_strimwidth($s['resposta'],0,80,'...')) : '<em>Aguardando...</em>' ?>
            <!-- Exibe funcionario destinado se a empresa ja respondeu e designou um -->
            <?php if ($s['func_nome']): ?>
              <br><br>
              <small style="color:var(--muted);font-size:11px">Funcionario destinado para o servico:<br>
              <?= e($s['func_nome']) ?><?= $s['func_tel'] ? ' — ' . e($s['func_tel']) : '' ?></small>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?>
      <div class="empty-state"><div class="icon">📭</div><p>Voce ainda nao fez nenhuma solicitacao.<br><a href="?aba=buscar" style="color:var(--purple)">Buscar empresas</a></p></div>
    <?php endif; ?>
  </div>

  <!-- ========== ABA: AVALIAR EMPRESAS ========== -->
  <?php elseif ($aba === 'avaliacoes'): ?>
  <div class="topbar"><div><h1>⭐ Avaliar Empresas</h1><p>Avalie os servicos que voce contratou</p></div></div>
  <?php if ($semAval): ?>
  <div style="display:grid;gap:18px">
    <!-- Loop nas solicitacoes concluidas sem avaliacao -->
    <?php foreach ($semAval as $s): ?>
    <div class="card">
      <div class="card-header">
        <div>
          <h2><?= e($s['emp_nome']) ?></h2>
          <p style="color:var(--muted);font-size:13px"><?= e($s['descricao']) ?></p>
        </div>
      </div>
      <form method="POST">
        <input type="hidden" name="acao" value="avaliar">
        <input type="hidden" name="solicitacao_id" value="<?= $s['id'] ?>"> <!-- ID da solicitacao avaliada -->
        <input type="hidden" name="empresa_id" value="<?= $s['empresa_id'] ?>"> <!-- ID da empresa avaliada -->
        <div class="form-grid two">
          <div class="form-group">
            <label>Nota (1 a 5)</label>
            <select name="nota" required>
              <option value="">Selecione</option>
              <!-- Loop de 5 ate 1: mostra as opcoes em ordem decrescente -->
              <?php for ($i=5;$i>=1;$i--): ?><option value="<?= $i ?>"><?= $i ?> ★</option><?php endfor; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Comentario</label>
            <input type="text" name="comentario" placeholder="Descreva sua experiencia...">
          </div>
        </div>
        <div style="margin-top:14px"><button type="submit" class="btn btn-primary">Enviar avaliacao</button></div>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <div class="empty-state"><div class="icon">✅</div><p>Nenhum servico pendente de avaliacao.</p></div>
  <?php endif; ?>
  <?php endif; ?>

</main>

<!-- ========== MODAL DE EMPRESA ========== -->
<!-- Exibido quando ?empresa=ID esta na URL -->
<?php if ($empSel): ?>
<div class="modal-backdrop open" id="empModal">
  <div class="modal-box" style="max-width:680px">
    <!-- Botao X fecha o modal voltando para a lista de empresas -->
    <button class="modal-close" onclick="window.location='?aba=buscar<?= $termo ? '&q='.urlencode($termo) : '' ?>'">×</button>

    <!-- Cabecalho com avatar, nome, cidade e estrelas -->
    <div style="display:flex;align-items:center;gap:16px;margin-bottom:20px">
      <div style="width:56px;height:56px;border-radius:16px;background:linear-gradient(135deg,var(--purple),var(--purple2));display:grid;place-items:center;font-weight:800;font-size:18px;flex-shrink:0;">
        <?= mb_strtoupper(mb_substr($empSel['nome'],0,2)) ?>
      </div>
      <div>
        <h2 style="font-size:22px"><?= e($empSel['nome']) ?></h2>
        <p style="color:var(--muted);font-size:13px"><?= e($empSel['cidade'].', '.$empSel['estado']) ?></p>
        <div class="stars"><?= $empSel['media'] ? formatStars((int)round($empSel['media'])) : '☆☆☆☆☆' ?>
          <span style="color:var(--muted);font-size:12px"><?= $empSel['media'] ? number_format($empSel['media'],1) : '—' ?> (<?= $empSel['total_av'] ?> av.)</span>
        </div>
      </div>
    </div>

    <p style="color:var(--muted);font-size:14px;margin-bottom:20px"><?= e($empSel['descricao']) ?></p>

    <!-- Servicos com checkboxes para selecao multipla -->
    <?php if ($empSel['servicos']): ?>
    <h3 style="margin-bottom:12px;font-size:15px">Servicos oferecidos</h3>
    <p style="color:var(--muted);font-size:12px;margin-bottom:10px">Selecione um ou mais servicos para incluir na solicitacao.</p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px" id="servicosGrid">
      <?php foreach ($empSel['servicos'] as $sv): ?>
      <!-- data-preco e data-nome sao atributos customizados lidos pelo JavaScript -->
      <label style="background:rgba(168,85,247,.08);border:1px solid rgba(168,85,247,.2);border-radius:14px;padding:14px;cursor:pointer;display:block;transition:.2s" class="srv-card" data-preco="<?= $sv['preco_medio'] ?? 0 ?>" data-nome="<?= e($sv['nome']) ?>">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px">
          <!-- onchange chama atualizarTotal() ao selecionar/desselecionar -->
          <input type="checkbox" name="servicos_sel[]" value="<?= e($sv['nome']) ?>" data-preco="<?= $sv['preco_medio'] ?? 0 ?>" style="width:16px;height:16px;accent-color:#a855f7;cursor:pointer" onchange="atualizarTotal()">
          <strong style="font-size:14px"><?= e($sv['nome']) ?></strong>
        </div>
        <p style="color:var(--muted);font-size:12px;margin:4px 0 6px 26px"><?= e($sv['descricao']) ?></p>
        <?php if($sv['preco_medio']): ?>
          <span style="color:#d8b4fe;font-weight:700;font-size:13px;margin-left:26px">R$ <?= number_format($sv['preco_medio'],2,',','.') ?></span>
        <?php endif; ?>
      </label>
      <?php endforeach; ?>
    </div>

    <!-- Box do total (aparece ao selecionar servicos via JavaScript) -->
    <div id="totalBox" style="display:none;background:rgba(168,85,247,.15);border:1px solid rgba(168,85,247,.3);border-radius:12px;padding:12px 16px;margin-bottom:16px;display:flex;justify-content:space-between;align-items:center">
      <span style="font-size:13px;color:var(--muted)">Total estimado dos servicos selecionados:</span>
      <strong style="color:#d8b4fe;font-size:16px" id="totalValor">R$ 0,00</strong>
    </div>
    <?php endif; ?>

    <!-- Formulario de solicitacao -->
    <h3 style="margin-bottom:14px;font-size:15px">📩 Solicitar servico</h3>
    <form method="POST" action="?aba=buscar" id="formSolicitar">
      <input type="hidden" name="acao" value="solicitar">
      <input type="hidden" name="empresa_id" value="<?= $empSel['id'] ?>">
      <div class="form-grid">
        <div class="form-group">
          <label>Descreva o que voce precisa *</label>
          <!-- id="descricaoSol" e usado pelo JS para preencher automaticamente -->
          <textarea name="descricao" id="descricaoSol" placeholder="Ex: Preciso instalar 3 tomadas no quarto..." required></textarea>
        </div>
        <div class="form-group">
          <label>Prioridade</label>
          <select name="prioridade">
            <option>Baixa</option>
            <option selected>Media</option> <!-- selected = opcao padrao -->
            <option>Alta</option>
          </select>
        </div>
      </div>
      <div style="margin-top:14px"><button type="submit" class="btn btn-primary">Enviar Solicitacao</button></div>
    </form>

    <!-- Avaliacoes recentes da empresa -->
    <?php if ($empSel['avaliacoes']): ?>
    <h3 style="margin:24px 0 12px;font-size:15px">💬 Avaliacoes recentes</h3>
    <?php foreach ($empSel['avaliacoes'] as $av): ?>
    <div style="background:rgba(255,255,255,.05);border-radius:12px;padding:14px;margin-bottom:10px">
      <div class="stars" style="font-size:13px"><?= formatStars($av['nota']) ?></div>
      <p style="color:var(--muted);font-size:13px;margin-top:4px"><?= e($av['comentario'] ?: 'Sem comentario.') ?></p>
      <small style="color:rgba(255,255,255,.35)"><?= e($av['u_nome']) ?> • <?= date('d/m/Y',strtotime($av['data'])) ?></small>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<script>
// ============================================================
// Funcao que atualiza o total ao selecionar/desselecionar servicos
// ============================================================
function atualizarTotal() {
    // Seleciona todos os checkboxes marcados
    const checks = document.querySelectorAll('input[name="servicos_sel[]"]:checked');
    let total = 0;
    let nomes = [];

    checks.forEach(c => {
        total += parseFloat(c.dataset.preco) || 0; // Soma os precos
        nomes.push(c.value);                        // Coleta os nomes
    });

    const box = document.getElementById('totalBox');
    const val = document.getElementById('totalValor');

    if (checks.length > 0) {
        box.style.display = 'flex'; // Mostra o box do total
        // toLocaleString formata o numero no padrao brasileiro
        val.textContent = 'R$ ' + total.toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2});
    } else {
        box.style.display = 'none'; // Esconde se nenhum selecionado
    }

    // Preenche automaticamente o campo de descricao com os servicos selecionados
    const desc = document.getElementById('descricaoSol');
    if (desc && nomes.length > 0) {
        desc.value = 'Servicos: ' + nomes.join(', ');
    } else if (desc) {
        desc.value = ''; // Limpa se nenhum selecionado
    }

    // Destaca visualmente os cards selecionados
    document.querySelectorAll('.srv-card').forEach(card => {
        const cb = card.querySelector('input[type=checkbox]');
        card.style.borderColor = cb.checked ? '#a855f7' : 'rgba(168,85,247,.2)';
        card.style.background  = cb.checked ? 'rgba(168,85,247,.2)' : 'rgba(168,85,247,.08)';
    });
}
</script>
</body>
</html>
