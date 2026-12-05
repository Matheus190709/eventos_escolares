<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config.php';

try {
    $pdo = conectarBanco();
} catch (Throwable $erro) {
    http_response_code(500);
    exit('Não foi possível conectar ao banco de dados. Confira o arquivo config.php e importe database/schema.sql.');
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function e(?string $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mensagem(string $texto, string $tipo = 'sucesso'): void
{
    $_SESSION['mensagem'] = ['texto' => $texto, 'tipo' => $tipo];
}

function exigirPerfil(string $perfil): void
{
    if (empty($_SESSION['usuario']) || $_SESSION['usuario']['perfil'] !== $perfil) {
        mensagem('Acesso não autorizado.', 'erro');
        header('Location: index.php');
        exit;
    }
}

function dataFormulario(?string $data): string
{
    return $data ? date('Y-m-d\TH:i', strtotime($data)) : '';
}

function validarCsrf(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
        http_response_code(419);
        exit('Sessão do formulário expirada. Atualize a página e tente novamente.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();
    $acao = $_POST['acao'] ?? '';

    try {
        if ($acao === 'cadastro') {
            $nome = trim($_POST['nome'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $turma = trim($_POST['turma'] ?? '');
            $senha = $_POST['senha'] ?? '';
            if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $turma === '' || strlen($senha) < 8) {
                throw new RuntimeException('Preencha todos os campos. A senha deve ter pelo menos 8 caracteres.');
            }
            $stmt = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, turma) VALUES (?, ?, ?, \'aluno\', ?)');
            $stmt->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $turma]);
            mensagem('Cadastro realizado. Entre com seu e-mail e senha.');
            header('Location: index.php');
            exit;
        }

        if ($acao === 'login') {
            $email = strtolower(trim($_POST['email'] ?? ''));
            $senha = $_POST['senha'] ?? '';
            $stmt = $pdo->prepare('SELECT id, nome, email, senha_hash, perfil, turma FROM usuarios WHERE email = ?');
            $stmt->execute([$email]);
            $usuario = $stmt->fetch();
            if (!$usuario || !password_verify($senha, $usuario['senha_hash'])) {
                throw new RuntimeException('E-mail ou senha inválidos.');
            }
            session_regenerate_id(true);
            unset($usuario['senha_hash']);
            $_SESSION['usuario'] = $usuario;
            mensagem('Login realizado com sucesso.');
            header('Location: index.php');
            exit;
        }

        if ($acao === 'sair') {
            $_SESSION = [];
            session_destroy();
            header('Location: index.php');
            exit;
        }

        if ($acao === 'criar_evento' || $acao === 'editar_evento') {
            exigirPerfil('organizador');
            $titulo = trim($_POST['titulo'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');
            $local = trim($_POST['local'] ?? '');
            $inicio = $_POST['inicio'] ?? '';
            $fim = $_POST['fim'] ?? '';
            $vagas = filter_var($_POST['vagas'] ?? null, FILTER_VALIDATE_INT);
            $inicioTs = strtotime($inicio);
            $fimTs = strtotime($fim);
            if ($titulo === '' || $descricao === '' || $local === '' || !$inicioTs || !$fimTs || $fimTs <= $inicioTs || !$vagas || $vagas < 1) {
                throw new RuntimeException('Confira os dados: o término deve ser posterior ao início e deve existir ao menos uma vaga.');
            }
            if ($acao === 'criar_evento') {
                $stmt = $pdo->prepare('INSERT INTO eventos (titulo, descricao, local, inicio, fim, vagas, organizador_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$titulo, $descricao, $local, date('Y-m-d H:i:s', $inicioTs), date('Y-m-d H:i:s', $fimTs), $vagas, $_SESSION['usuario']['id']]);
                mensagem('Evento cadastrado.');
            } else {
                $id = (int) ($_POST['evento_id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE eventos SET titulo=?, descricao=?, local=?, inicio=?, fim=?, vagas=? WHERE id=? AND organizador_id=? AND status <> 'cancelado'");
                $stmt->execute([$titulo, $descricao, $local, date('Y-m-d H:i:s', $inicioTs), date('Y-m-d H:i:s', $fimTs), $vagas, $id, $_SESSION['usuario']['id']]);
                mensagem($stmt->rowCount() ? 'Evento atualizado.' : 'Nenhuma alteração foi realizada.');
            }
            header('Location: index.php');
            exit;
        }

        if ($acao === 'cancelar_evento') {
            exigirPerfil('organizador');
            $stmt = $pdo->prepare("UPDATE eventos SET status='cancelado' WHERE id=? AND organizador_id=? AND status <> 'cancelado'");
            $stmt->execute([(int) ($_POST['evento_id'] ?? 0), $_SESSION['usuario']['id']]);
            mensagem('Evento cancelado.');
            header('Location: index.php');
            exit;
        }

        if ($acao === 'inscrever') {
            exigirPerfil('aluno');
            $eventoId = (int) ($_POST['evento_id'] ?? 0);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT id, vagas, inicio, status FROM eventos WHERE id=? FOR UPDATE");
            $stmt->execute([$eventoId]);
            $evento = $stmt->fetch();
            if (!$evento || $evento['status'] !== 'aberto' || strtotime($evento['inicio']) <= time()) {
                throw new RuntimeException('Este evento não está disponível para novas inscrições.');
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM inscricoes WHERE evento_id=? AND status IN ('confirmada','presente')");
            $stmt->execute([$eventoId]);
            $ocupadas = (int) $stmt->fetchColumn();
            if ($ocupadas >= (int) $evento['vagas']) {
                throw new RuntimeException('As vagas deste evento já foram preenchidas.');
            }
            $stmt = $pdo->prepare('SELECT id, status FROM inscricoes WHERE aluno_id=? AND evento_id=?');
            $stmt->execute([$_SESSION['usuario']['id'], $eventoId]);
            $existente = $stmt->fetch();
            if ($existente && $existente['status'] !== 'cancelada') {
                throw new RuntimeException('O aluno já possui uma inscrição ativa neste evento.');
            }
            if ($existente) {
                $stmt = $pdo->prepare("UPDATE inscricoes SET status='confirmada', data_inscricao=CURRENT_TIMESTAMP WHERE id=?");
                $stmt->execute([$existente['id']]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO inscricoes (aluno_id, evento_id) VALUES (?, ?)');
                $stmt->execute([$_SESSION['usuario']['id'], $eventoId]);
            }
            $pdo->commit();
            mensagem('Inscrição confirmada.');
            header('Location: index.php');
            exit;
        }

        if ($acao === 'cancelar_inscricao') {
            exigirPerfil('aluno');
            $stmt = $pdo->prepare("UPDATE inscricoes SET status='cancelada' WHERE id=? AND aluno_id=? AND status='confirmada'");
            $stmt->execute([(int) ($_POST['inscricao_id'] ?? 0), $_SESSION['usuario']['id']]);
            mensagem('Inscrição cancelada.');
            header('Location: index.php');
            exit;
        }

        if ($acao === 'registrar_presenca') {
            exigirPerfil('organizador');
            $stmt = $pdo->prepare("UPDATE inscricoes i INNER JOIN eventos ev ON ev.id=i.evento_id SET i.status='presente' WHERE i.id=? AND ev.organizador_id=? AND i.status='confirmada'");
            $stmt->execute([(int) ($_POST['inscricao_id'] ?? 0), $_SESSION['usuario']['id']]);
            mensagem('Presença registrada.');
            header('Location: index.php?participantes=' . (int) ($_POST['evento_id'] ?? 0));
            exit;
        }

        throw new RuntimeException('Ação inválida.');
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        mensagem($erro instanceof PDOException && (string) $erro->getCode() === '23000'
            ? 'Já existe um cadastro com esses dados.'
            : $erro->getMessage(), 'erro');
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
        exit;
    }
}

$usuario = $_SESSION['usuario'] ?? null;
$aviso = $_SESSION['mensagem'] ?? null;
unset($_SESSION['mensagem']);
$editarEvento = null;
$participantesEvento = null;
$eventos = [];
$minhasInscricoes = [];

if ($usuario && $usuario['perfil'] === 'organizador') {
    if (isset($_GET['editar'])) {
        $stmt = $pdo->prepare("SELECT * FROM eventos WHERE id=? AND organizador_id=? AND status <> 'cancelado'");
        $stmt->execute([(int) $_GET['editar'], $usuario['id']]);
        $editarEvento = $stmt->fetch() ?: null;
    }
    if (isset($_GET['participantes'])) {
        $stmt = $pdo->prepare('SELECT * FROM eventos WHERE id=? AND organizador_id=?');
        $stmt->execute([(int) $_GET['participantes'], $usuario['id']]);
        $participantesEvento = $stmt->fetch() ?: null;
    }
    $stmt = $pdo->prepare("SELECT ev.*, (SELECT COUNT(*) FROM inscricoes i WHERE i.evento_id=ev.id AND i.status IN ('confirmada','presente')) AS ocupadas FROM eventos ev WHERE ev.organizador_id=? ORDER BY ev.inicio DESC");
    $stmt->execute([$usuario['id']]);
    $eventos = $stmt->fetchAll();
    if ($participantesEvento) {
        $stmt = $pdo->prepare('SELECT i.id AS inscricao_id, i.status, i.data_inscricao, u.nome, u.email, u.turma FROM inscricoes i JOIN usuarios u ON u.id=i.aluno_id WHERE i.evento_id=? ORDER BY u.nome');
        $stmt->execute([$participantesEvento['id']]);
        $participantes = $stmt->fetchAll();
    }
} elseif ($usuario && $usuario['perfil'] === 'aluno') {
    $eventos = $pdo->query("SELECT ev.*, u.nome AS organizador_nome, (SELECT COUNT(*) FROM inscricoes i WHERE i.evento_id=ev.id AND i.status IN ('confirmada','presente')) AS ocupadas FROM eventos ev JOIN usuarios u ON u.id=ev.organizador_id WHERE ev.status <> 'cancelado' ORDER BY ev.inicio ASC")->fetchAll();
    $stmt = $pdo->prepare('SELECT i.id AS inscricao_id, i.status, i.data_inscricao, ev.titulo, ev.local, ev.inicio FROM inscricoes i JOIN eventos ev ON ev.id=i.evento_id WHERE i.aluno_id=? ORDER BY ev.inicio DESC');
    $stmt->execute([$usuario['id']]);
    $minhasInscricoes = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Eventos Escolares</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topo">
    <div class="container topo-conteudo">
        <div><strong>Eventos Escolares</strong><span>Organização e participação em atividades da escola</span></div>
        <?php if ($usuario): ?>
            <div class="usuario-area"><span><?= e($usuario['nome']) ?> · <?= e(ucfirst($usuario['perfil'])) ?></span>
                <form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="sair"><button class="botao secundario" type="submit">Sair</button></form>
            </div>
        <?php endif; ?>
    </div>
</header>
<main class="container">
    <?php if ($aviso): ?><div class="aviso <?= e($aviso['tipo']) ?>"><?= e($aviso['texto']) ?></div><?php endif; ?>

    <?php if (!$usuario): ?>
        <section class="apresentacao"><h1>Participe dos eventos da escola</h1><p>Consulte atividades, acompanhe as inscrições e organize eventos em um só lugar.</p></section>
        <div class="colunas">
            <section class="painel"><h2>Entrar</h2>
                <form method="post" class="formulario"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="login">
                    <label>E-mail<input type="email" name="email" required></label><label>Senha<input type="password" name="senha" required></label><button class="botao" type="submit">Entrar</button>
                </form>
            </section>
            <section class="painel"><h2>Criar conta de aluno</h2>
                <form method="post" class="formulario"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="cadastro">
                    <label>Nome completo<input type="text" name="nome" maxlength="120" required></label><label>E-mail<input type="email" name="email" maxlength="180" required></label><label>Turma<input type="text" name="turma" maxlength="30" placeholder="Ex.: 2º DS" required></label><label>Senha (mínimo 8 caracteres)<input type="password" name="senha" minlength="8" required></label><button class="botao" type="submit">Cadastrar</button>
                </form>
            </section>
        </div>
        <p class="observacao">O cadastro público cria apenas contas de aluno. A conta de organizador é criada separadamente pelo responsável pelo sistema.</p>

    <?php elseif ($usuario['perfil'] === 'organizador'): ?>
        <section class="apresentacao"><h1>Painel do organizador</h1><p>Cadastre eventos e acompanhe as inscrições dos alunos.</p></section>
        <section class="painel">
            <h2><?= $editarEvento ? 'Editar evento' : 'Cadastrar evento' ?></h2>
            <form method="post" class="formulario grade-form">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="acao" value="<?= $editarEvento ? 'editar_evento' : 'criar_evento' ?>">
                <?php if ($editarEvento): ?><input type="hidden" name="evento_id" value="<?= (int) $editarEvento['id'] ?>"><?php endif; ?>
                <label>Título<input name="titulo" maxlength="150" required value="<?= e($editarEvento['titulo'] ?? '') ?>"></label>
                <label>Local<input name="local" maxlength="150" required value="<?= e($editarEvento['local'] ?? '') ?>"></label>
                <label>Início<input type="datetime-local" name="inicio" required value="<?= e(dataFormulario($editarEvento['inicio'] ?? null)) ?>"></label>
                <label>Término<input type="datetime-local" name="fim" required value="<?= e(dataFormulario($editarEvento['fim'] ?? null)) ?>"></label>
                <label>Quantidade de vagas<input type="number" name="vagas" min="1" required value="<?= e((string) ($editarEvento['vagas'] ?? '')) ?>"></label>
                <label class="campo-largo">Descrição<textarea name="descricao" rows="3" required><?= e($editarEvento['descricao'] ?? '') ?></textarea></label>
                <div class="campo-largo acoes-form"><button class="botao" type="submit"><?= $editarEvento ? 'Salvar alterações' : 'Cadastrar evento' ?></button><?php if ($editarEvento): ?><a class="botao secundario link-botao" href="index.php">Cancelar edição</a><?php endif; ?></div>
            </form>
        </section>
        <section class="painel"><h2>Eventos cadastrados</h2>
            <?php if (!$eventos): ?><p>Nenhum evento cadastrado até o momento.</p><?php else: ?>
                <div class="lista">
                <?php foreach ($eventos as $ev): ?>
                    <article class="evento"><div><h3><?= e($ev['titulo']) ?></h3><p><?= e($ev['descricao']) ?></p><p class="detalhes"><?= e($ev['local']) ?> · <?= date('d/m/Y H:i', strtotime($ev['inicio'])) ?> · <?= (int) $ev['ocupadas'] ?>/<?= (int) $ev['vagas'] ?> vagas ocupadas · Status: <?= e($ev['status']) ?></p></div>
                    <div class="acoes"><a class="botao secundario link-botao" href="?editar=<?= (int) $ev['id'] ?>">Editar</a><a class="botao secundario link-botao" href="?participantes=<?= (int) $ev['id'] ?>">Inscritos</a>
                    <?php if ($ev['status'] !== 'cancelado'): ?><form method="post" onsubmit="return confirm('Deseja cancelar este evento?')"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="cancelar_evento"><input type="hidden" name="evento_id" value="<?= (int) $ev['id'] ?>"><button class="botao perigo" type="submit">Cancelar</button></form><?php endif; ?></div></article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php if ($participantesEvento): ?>
            <section class="painel"><h2>Inscritos: <?= e($participantesEvento['titulo']) ?></h2>
                <?php if (!$participantes): ?><p>Ainda não há inscrições.</p><?php else: ?><div class="tabela-wrap"><table><thead><tr><th>Aluno</th><th>Turma</th><th>E-mail</th><th>Situação</th><th>Ação</th></tr></thead><tbody>
                <?php foreach ($participantes as $p): ?><tr><td><?= e($p['nome']) ?></td><td><?= e($p['turma']) ?></td><td><?= e($p['email']) ?></td><td><?= e($p['status']) ?></td><td><?php if ($p['status'] === 'confirmada'): ?><form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="registrar_presenca"><input type="hidden" name="inscricao_id" value="<?= (int) $p['inscricao_id'] ?>"><input type="hidden" name="evento_id" value="<?= (int) $participantesEvento['id'] ?>"><button class="botao pequeno" type="submit">Registrar presença</button></form><?php else: ?>- <?php endif; ?></td></tr><?php endforeach; ?>
                </tbody></table></div><?php endif; ?>
            </section>
        <?php endif; ?>

    <?php else: ?>
        <section class="apresentacao"><h1>Olá, <?= e($usuario['nome']) ?>!</h1><p>Consulte os eventos disponíveis e gerencie suas inscrições.</p></section>
        <section class="painel"><h2>Eventos disponíveis</h2>
            <?php if (!$eventos): ?><p>Não existem eventos cadastrados.</p><?php else: ?><div class="lista">
                <?php foreach ($eventos as $ev): $lotado = (int) $ev['ocupadas'] >= (int) $ev['vagas']; $futuro = strtotime($ev['inicio']) > time(); ?>
                    <article class="evento"><div><h3><?= e($ev['titulo']) ?></h3><p><?= e($ev['descricao']) ?></p><p class="detalhes">Local: <?= e($ev['local']) ?> · Início: <?= date('d/m/Y H:i', strtotime($ev['inicio'])) ?> · Organizador: <?= e($ev['organizador_nome']) ?></p><p class="detalhes">Vagas ocupadas: <?= (int) $ev['ocupadas'] ?> de <?= (int) $ev['vagas'] ?></p></div>
                    <div class="acoes"><?php if ($ev['status'] === 'aberto' && $futuro && !$lotado): ?><form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="inscrever"><input type="hidden" name="evento_id" value="<?= (int) $ev['id'] ?>"><button class="botao" type="submit">Inscrever-se</button></form><?php elseif ($lotado): ?><span class="tag">Vagas preenchidas</span><?php elseif (!$futuro): ?><span class="tag">Inscrições encerradas</span><?php else: ?><span class="tag">Indisponível</span><?php endif; ?></div></article>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </section>
        <section class="painel"><h2>Minhas inscrições</h2>
            <?php if (!$minhasInscricoes): ?><p>O aluno ainda não possui inscrições.</p><?php else: ?><div class="tabela-wrap"><table><thead><tr><th>Evento</th><th>Local</th><th>Data</th><th>Situação</th><th>Ação</th></tr></thead><tbody>
            <?php foreach ($minhasInscricoes as $i): ?><tr><td><?= e($i['titulo']) ?></td><td><?= e($i['local']) ?></td><td><?= date('d/m/Y H:i', strtotime($i['inicio'])) ?></td><td><?= e($i['status']) ?></td><td><?php if ($i['status'] === 'confirmada' && strtotime($i['inicio']) > time()): ?><form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="cancelar_inscricao"><input type="hidden" name="inscricao_id" value="<?= (int) $i['inscricao_id'] ?>"><button class="botao perigo pequeno" type="submit">Cancelar</button></form><?php else: ?>- <?php endif; ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<footer><div class="container">Projeto acadêmico - Sistema de Gerenciamento de Eventos Escolares</div></footer>
</body>
</html>
