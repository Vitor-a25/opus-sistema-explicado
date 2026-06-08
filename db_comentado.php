<?php
// ============================================================
// OPUS - includes/db.php
// Responsável pela conexão com o banco de dados e backup automático
// ============================================================

// Define constantes globais de configuração do banco.
// "define" cria valores fixos que não podem ser alterados durante a execução.
define('DB_HOST', 'localhost');           // Endereço do servidor MySQL
define('DB_USER', 'root');               // Usuário do banco
define('DB_PASS', '');                   // Senha do banco (vazia no XAMPP padrão)
define('DB_NAME', 'plataforma_servicos');// Nome do banco de dados

// ============================================================
// FUNÇÃO getDB() — Retorna a conexão com o banco de dados
// Usa o padrão Singleton: cria a conexão UMA VEZ e reutiliza
// ============================================================
function getDB(): PDO {
    // "static" mantém o valor entre chamadas da função
    // Na primeira chamada $pdo é null; nas seguintes já tem a conexão
    static $pdo = null;

    if ($pdo === null) { // Só cria a conexão se ainda não existe
        try {
            // DSN (Data Source Name): string que identifica o banco
            // formato: "mysql:host=SERVIDOR;dbname=BANCO;charset=CODIFICACAO"
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

            // Cria o objeto PDO (PHP Data Objects) — forma segura de acessar o banco
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                // Lança exceção em caso de erro (em vez de falhar silenciosamente)
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                // Retorna resultados como array associativo (ex: $row['nome'])
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Desativa emulação de prepared statements (mais seguro)
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            // Se a conexão falhar, exibe mensagem de erro em JSON e para a execução
            die(json_encode(['erro' => 'Falha na conexão com o banco de dados: ' . $e->getMessage()]));
        }
    }

    return $pdo; // Retorna a conexão (nova ou já existente)
}

// ============================================================
// FUNÇÃO fazerBackupAutomatico() — Backup diário automático
// Chamada pelo auth.php a cada acesso autenticado
// ============================================================
function fazerBackupAutomatico(): void {
    // Define o caminho da pasta de backups (uma pasta acima de includes/)
    $dir = __DIR__ . '/../backups/';

    // Cria a pasta se não existir (0755 = permissões de leitura/escrita)
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    // Verifica se já existe backup de hoje
    $hoje = date('Ymd'); // Ex: "20260601"
    $arquivosHoje = glob($dir . 'opus_backup_' . $hoje . '*.sql');

    // Se já tem backup hoje, encerra a função sem fazer nada
    if (!empty($arquivosHoje)) return;

    try {
        $db = getDB();

        // Monta o conteúdo SQL do backup com cabeçalho
        $sql  = "-- OPUS | Backup automático gerado em " . date('d/m/Y H:i:s') . "\n";
        $sql .= "-- ============================================================\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n"; // Desativa verificação de FK durante restauração

        // Busca o nome de todas as tabelas do banco
        $tabelas = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tabelas as $tabela) {
            // Adiciona comando para recriar a tabela do zero
            $sql .= "-- Tabela: $tabela\n";
            $sql .= "DROP TABLE IF EXISTS `$tabela`;\n"; // Remove se existir

            // Pega o SQL de criação da tabela (estrutura completa)
            $create = $db->query("SHOW CREATE TABLE `$tabela`")->fetch();
            $sql .= $create['Create Table'] . ";\n\n";

            // Busca todos os registros da tabela
            $rows = $db->query("SELECT * FROM `$tabela`")->fetchAll(PDO::FETCH_ASSOC);

            if ($rows) {
                $sql .= "INSERT INTO `$tabela` VALUES\n";
                $values = [];

                foreach ($rows as $row) {
                    // Escapa cada valor para evitar problemas com aspas e caracteres especiais
                    $escaped = array_map(function($v) use ($db) {
                        return is_null($v) ? 'NULL' : $db->quote($v); // NULL ou valor entre aspas
                    }, array_values($row));

                    $values[] = '(' . implode(', ', $escaped) . ')'; // (val1, val2, val3)
                }

                // Junta todas as linhas separadas por vírgula
                $sql .= implode(",\n", $values) . ";\n\n";
            }
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n"; // Reativa verificação de FK

        // Salva o arquivo com nome único baseado na data e hora
        $arquivo = $dir . 'opus_backup_' . date('Ymd_His') . '.sql';
        file_put_contents($arquivo, $sql); // Escreve o conteúdo no arquivo

        // Garante que a tabela de log existe
        $db->exec("CREATE TABLE IF NOT EXISTS backup_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            arquivo VARCHAR(255),
            tamanho INT,
            criado_em DATETIME DEFAULT NOW()
        )");

        // Registra o backup no histórico
        $db->prepare("INSERT INTO backup_log (arquivo, tamanho) VALUES (?, ?)")
           ->execute([basename($arquivo), strlen($sql)]);

        // Remove backups com mais de 7 dias para economizar espaço
        $todos = glob($dir . 'opus_backup_*.sql');
        foreach ($todos as $f) {
            if (filemtime($f) < strtotime('-7 days')) {
                unlink($f); // Apaga o arquivo físico
            }
        }

    } catch (Exception $e) {
        // Silencia erros de backup para não interromper o uso do sistema
    }
}
