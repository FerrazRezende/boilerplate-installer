# boilerplate-installer

CLI para criar novos projetos a partir do [`FerrazRezende/laravel-boilerplate`](https://github.com/FerrazRezende/laravel-boilerplate).

Ambos os repositórios são públicos: não é preciso conta no GitHub, chave SSH nem token para instalar ou usar.

## Requisitos

O instalador confere, antes de baixar qualquer coisa, que a máquina tem:

- PHP 8.5 ou superior;
- `composer` no `PATH`;
- `npm` no `PATH`.

O projeto gerado roda em Docker (`make setup`), mas o instalador precisa do PHP e
do Composer do host para preparar o projeto antes.

## Instalação (uma vez por máquina)

```bash
composer global require ferrazrezende/boilerplate-installer
```

### Colocando o `boilerplate` no `PATH`

O Composer instala o comando, mas não altera o `PATH` da sua máquina. Sem esse
passo, o shell responde `boilerplate: comando não encontrado`. Descubra a
pasta certa com:

```bash
composer global config bin-dir --absolute
```

Em Linux e macOS, adicione essa pasta ao `PATH` (o exemplo usa o caminho padrão
do Linux; se o comando acima mostrou outro, troque) e abra um novo terminal:

```bash
echo 'export PATH="$HOME/.config/composer/vendor/bin:$PATH"' >> ~/.bashrc
source ~/.bashrc
```

No macOS com zsh, grave em `~/.zshrc` em vez de `~/.bashrc`. No Windows, adicione
`%APPDATA%\Composer\vendor\bin` às variáveis de ambiente do usuário.

## Uso

```bash
boilerplate new meu-app                # abre o seletor de opções
boilerplate new .                      # instala na pasta atual, mantendo o .git
boilerplate new meu-app --obs --ai     # ou passe as flags direto
boilerplate new meu-app --mobile       # inclui o app mobile e a API de tokens
boilerplate new meu-app --obs --mvc    # as opções combinam
```

Rodando sem nenhuma flag de feature num terminal, o instalador abre um seletor
para você marcar o que quer. Flag passada explicitamente vence e pula o
seletor, então script e CI se comportam exatamente como escrito;
`--no-interaction` assume nenhuma feature.

Com `boilerplate new .` o projeto leva o nome da pasta atual e é instalado
**dentro dela**, sem recriá-la, então um repositório que já existe ali (o
`.git` e o histórico) continua o mesmo. O instalador mescla:

- os arquivos do boilerplate vencem em caso de conflito. O `README.md` seu é
  trocado pelo do boilerplate, e cada arquivo substituído aparece como aviso no
  final;
- o que já estava na pasta e o boilerplate não tem (por exemplo `graft/`) é
  mantido e entra no `.gitignore` do projeto, para não aparecer como alteração
  nova no `git status`. O `.git` nunca é listado.

A pasta atual não pode ser a sua home nem a raiz. Se há algo que você não quer
perder, faça commit antes: os arquivos substituídos não vão para a lixeira.

Opções:

- `--obs` — inclui o módulo de observabilidade: uma trait `TracksProgress` que
  os jobs usam para reportar quanto falta, o progresso guardado no Redis e
  transmitido por Reverb, e a tela `/system/jobs` com as barras ao vivo. O
  Horizon continua sendo o lugar de investigar falhas; esta tela é a visão ao
  vivo, e linka para ele.
- `--ai` — inclui o assistente: o Laravel AI SDK configurado, com um balão de
  chat no app e um chat na landing page. Preencha uma key de provider no `.env`
  (`ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, …) e ele responde; sem key, os chats
  informam que não estão configurados em vez de quebrar. O chat público é
  limitado por IP, já que qualquer visitante o alcança.

- `--mobile` — inclui o app mobile e a API que ele usa. `mobile/` é um projeto
  Vue 3 próprio (Vite, TypeScript, vue-router) que descobre as telas de cada
  módulo por convenção (`Modules/<Nome>/mobile/routes.ts`) e fala com a API por
  token do Sanctum em `/api/v1`: login, registro, logout e `GET /api/v1/me`, a
  foto de sessão com usuário, permissões e features; também gerencia os
  dispositivos conectados (`/api/v1/tokens`), autoriza os canais de broadcast
  por token e aceita escritas offline idempotentes (`Idempotency-Key`). Rode `npm install` e
  `npm run build` dentro de `mobile/` para gerar o `dist/`, que você embrulha
  com Tauri, Electron ou outro shell. Sem a flag, o projeto não tem `mobile/`,
  nem as rotas `/api/v1`, nem o Sanctum (a API pública de features também sai,
  porque autenticava por token).
- `--mvc` — converte o projeto para o layout MVC padrão do Laravel: tudo em
  `app/` com namespace `App\`, rotas em `routes/`, traduções em `lang/` e as
  páginas Vue em `resources/js/Pages`, sem `nwidart/laravel-modules`. A
  conversão é feita pelo `scripts/to-mvc.php` do próprio boilerplate, que se
  remove ao terminar.
- `--ref=<branch|tag|sha>` — versão do boilerplate a baixar. Por padrão é a tag
  igual à versão do instalador (`boilerplate --version`): cada release do
  instalador gera o boilerplate da sua época. Rodando a partir de um checkout
  (versão `dev`), o padrão é `main`.
- `--force` — substitui o diretório de destino se ele já existir e não estiver
  vazio. O projeto antigo só sai do lugar depois que o novo ficou pronto: se a
  instalação falhar, ele continua intacto. O instalador recusa `.`, `..`, a sua
  home e qualquer diretório que contenha o atual. Se o projeto antigo tinha
  arquivos de root (criados pelo Docker), ele é movido para uma pasta oculta ao
  lado e o instalador diz onde, em vez de falhar no fim.

Depois de criar o projeto:

```bash
cd meu-app
make setup
```

## Limite de uso da API do GitHub

O download é anônimo e a API do GitHub permite 60 chamadas por hora por IP. Isso é
folgado para uso normal, mas pode apertar em CI compartilhado. Se bater o limite,
o instalador diz isso explicitamente em vez de falhar de forma obscura.

## Releases

Cada release do instalador precisa de uma tag com o mesmo nome no
`laravel-boilerplate` (`v1.2.0` no instalador, `v1.2.0` no boilerplate); é ela
que `--ref` usa por padrão.

## Desenvolvimento

```bash
composer install
vendor/bin/phpunit
```

`tests/RealBoilerplateTest.php` instala o boilerplate de verdade, com `composer` e
`npm` reais e rede, e por isso só roda quando você aponta um checkout local:

```bash
BOILERPLATE_SOURCE=/caminho/do/laravel-boilerplate BOILERPLATE_REF=v1.2.0 vendor/bin/phpunit --filter=RealBoilerplateTest
```
