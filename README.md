# Sistema de Gerenciamento de Eventos Escolares

Projeto acadêmico para organizar eventos realizados no ambiente escolar. A aplicação permite que alunos consultem eventos e façam ou cancelem inscrições. O organizador pode cadastrar, editar e cancelar eventos, consultar os inscritos e registrar presenças.

## Tecnologias

- PHP 8.1 ou superior
- MySQL 8.0 ou MariaDB compatível
- HTML5 e CSS3
- PDO para acesso ao banco de dados

## Estrutura

```text
sistema-eventos-escolares/
├── database/
│   └── schema.sql
├── diagramas/
│   ├── casos_uso.dot
│   ├── casos_uso.png
│   ├── classes.dot
│   └── classes.png
├── scripts/
│   └── criar_organizador.php
├── config.php
├── index.php
├── style.css
└── README.md
```

## Instalação local com XAMPP

1. Instale e inicie os serviços Apache e MySQL pelo XAMPP.
2. Copie a pasta do projeto para `C:\xampp\htdocs\sistema-eventos-escolares`.
3. Abra o phpMyAdmin em `http://localhost/phpmyadmin`.
4. Importe o arquivo `database/schema.sql`. O script cria o banco `eventos_escolares` e as tabelas `usuarios`, `eventos` e `inscricoes`.
5. Confira os dados de conexão em `config.php`. A configuração inicial considera o usuário `root` sem senha, comum em instalações locais do XAMPP.
6. No terminal, entre na pasta do projeto e execute `php scripts/criar_organizador.php`. Informe nome, e-mail e senha para criar a conta de organizador.
7. Acesse `http://localhost/sistema-eventos-escolares/`.
8. Faça cadastro como aluno pela tela inicial ou entre com a conta de organizador criada no passo 6.

## Funcionalidades incluídas

- Cadastro de alunos e autenticação de usuários.
- Cadastro, edição e cancelamento de eventos pelo organizador.
- Consulta dos eventos cadastrados.
- Inscrição e cancelamento de inscrição do aluno.
- Verificação de limite de vagas e prevenção de inscrições duplicadas.
- Consulta de inscritos e registro de presença pelo organizador.
- Associação muitos para muitos entre alunos e eventos, implementada pela tabela `inscricoes`.
- Senhas armazenadas com `password_hash` e consultas parametrizadas por PDO.

## Regras de negócio principais

- Apenas usuários com perfil de aluno podem realizar inscrições.
- Apenas organizadores podem gerenciar os eventos que cadastraram.
- Uma inscrição ativa por aluno em cada evento é permitida.
- O total de inscrições confirmadas e presenças registradas não pode ultrapassar o número de vagas.
- A inscrição só pode ocorrer antes do início de um evento aberto.
- O aluno pode cancelar sua inscrição antes do início do evento.
- Uma inscrição cancelada pode ser reativada, desde que ainda exista vaga.

## Observações

Este código é uma versão inicial acadêmica para execução local. Antes de uma publicação real, devem ser realizadas revisão de segurança, testes, configuração de ambiente e adequação à política de privacidade da instituição. O script de criação de organizador deve ser executado apenas localmente e não deve ficar disponível em hospedagem pública.

## Publicação no GitHub

1. Crie um repositório público com o nome `sistema-eventos-escolares`.
2. Envie todos os arquivos do projeto, exceto configurações locais que contenham senhas reais.
3. Cada integrante deve realizar uma contribuição efetiva e um commit identificado por sua própria conta.
4. Copie o endereço público do repositório para a entrega.

Exemplo dos comandos iniciais:

```bash
git init
git add .
git commit -m "Adiciona estrutura inicial do sistema de eventos escolares"
git branch -M main
git remote add origin https://github.com/SEU-USUARIO/sistema-eventos-escolares.git
git push -u origin main
```

Cada integrante pode trabalhar em uma funcionalidade ou documentação, enviar suas alterações e registrar seu próprio commit. O histórico deve refletir o trabalho realmente realizado por cada pessoa.
