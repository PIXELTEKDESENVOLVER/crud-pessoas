# Roteiro da apresentação (cerca de 10 minutos)

Antes de começar, **no dia da apresentação** (o seed cria as consultas em volta do dia da
primeira subida; evite domingo, que não tem consultas): `docker compose down -v` e depois
`docker compose up --build`. Com a stack no ar, deixe o navegador em <http://127.0.0.1:8080>
e um terminal aberto na raiz do projeto.

## 1. O problema (1 min)

- Partimos do CRUD de pessoas do livro *Programação Web, Padrões e SOLID*.
- Transformamos num **sistema de recepção de clínica**: o cadastro de pessoa já tinha os campos
  de identificação usados na saúde (nome, CPF, RG, nome da mãe), então virou Paciente.
- Regra que seguimos o tempo todo: **sem framework** e com as camadas do livro
  (Controller → Service → Repository).

## 2. Demonstração (4 min)

1. **Login.** Abrir o site: ele leva à tela de login. Clicar em "Entrar" vazio mostra o erro em
   cada campo. Entrar com `recepcao@clinica.local` / `recepcao123`.
2. **Painel.** Mostrar os quatro cards, a agenda de hoje e o gráfico por especialidade.
   Clicar em "Confirmar chegada" numa consulta: o card "Aguardando" sobe 1.
3. **Agenda.** Marcar uma consulta. Tentar marcar outra com o mesmo médico no mesmo horário:
   o erro aparece embaixo do Horário. Cancelar uma consulta e mostrar que o status muda.
4. **Pacientes.** Buscar "jose" (acha "José"). Abrir o **Histórico** de um paciente. Tentar
   excluir quem tem consultas: aparece o aviso de `409`.
5. **Médicos.** "Desativar" um médico do seed: aparece o aviso de que ele tem consultas futuras
   (o `409` da API), porque a agenda não pode ficar sem médico. Depois "Ativar" a Sílvia Moura
   (a única inativa, sem consultas): ela aparece no select de médicos da Agenda; desativar de
   novo e ela some.
6. **Sair.** Clicar em "Sair" e mostrar que o Painel pede login de novo.

## 3. Como está feito (3 min)

- **Camadas.** Seguir uma requisição: `backend/src/Routes.php` → `Controller/ConsultaController.php`
  → `Service/ConsultaService.php` → `Repository/PdoConsultaRepository.php`. O SQL só existe no
  repositório; o serviço não conhece HTTP; o controller não tem regra de negócio.
- **Conflito de horário em duas camadas.** O serviço avisa no campo (`422`), e o banco garante
  com `UNIQUE` (`horario_ativo`) mesmo com duas requisições ao mesmo tempo (`409`).
- **Relógio injetado.** "Hoje", "passado" e "o mês" vêm de `Relogio`; nos testes a hora é fixa.
- **Dois bancos, o mesmo código.** MySQL no Docker, SQLite local e nos testes, escolhidos por
  `DB_DRIVER`.
- **Login.** A senha fica só como hash; o banco guarda só o SHA-256 do token; o `Bootstrap`
  devolve `401` em toda rota, menos `/health` e `/login`.

## 4. Testes (1 min)

Rodar ao vivo (cada um leva segundos):

```bash
docker compose --profile testes run --rm unidade          # 526 casos
docker compose --profile testes run --rm testes           # 119 casos HTTP, banco temporário
docker compose --profile testes run --rm unidade-mysql    # 108 casos de contrato no MySQL
docker compose --profile testes run --rm frontend-testes  # 207 casos do front
```

Destacar o **teste de contrato**: as mesmas promessas passam no SQLite, no MySQL e num dublê
em memória (`backend/tests/contrato*.php`).

## 5. Fechamento (1 min)

- O que melhoramos e por quê: a tabela no topo do `README.md`.
- O que ficou de fora de propósito (README, seção "Limitações"): perfil de médico, limite de
  tentativas de login, HTTPS e paginação.

## Perguntas prováveis

- **Por que não usar framework?** Restrição do trabalho, e mostra o que o framework faria por nós
  (roteador, autoload, injeção de dependência) em poucas linhas.
- **Por que o conflito também no banco, se o serviço já checa?** Duas requisições ao mesmo tempo
  passam pela checagem do serviço antes de qualquer uma gravar; só o `UNIQUE` do banco barra a
  segunda.
- **Por que token e não sessão do PHP?** Frontend e API estão em origens diferentes (`:8080` e
  `:8081`); um cabeçalho `Authorization` evita depender de cookie entre origens.
- **E se o banco cair?** `/health` responde sem abrir conexão; as outras rotas
  respondem `500` com mensagem genérica, e o detalhe vai para o log do container.
