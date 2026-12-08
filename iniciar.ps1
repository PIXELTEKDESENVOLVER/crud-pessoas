# Sobe o sistema no localhost sem Docker, usando o servidor embutido do PHP.
#   API (backend):  http://127.0.0.1:8081
#   Site (frontend): http://127.0.0.1:8080
# Uso: abra o PowerShell na pasta do projeto e rode  .\iniciar.ps1
# Para parar: feche a janela ou aperte Ctrl+C.

$raiz = $PSScriptRoot

# Sem Docker o banco é SQLite (backend/var/clinica.sqlite). Cria as tabelas se
# ainda não existirem e grava os dados de demonstração se o banco estiver vazio.
php "$raiz\backend\bin\init-db.php"
if ($LASTEXITCODE -ne 0) {
    Write-Host "Não foi possível preparar o banco. Leia a mensagem acima." -ForegroundColor Red
    exit 1
}

php "$raiz\backend\bin\seed.php"

# Backend em uma janela separada; o frontend fica nesta.
Start-Process php -ArgumentList "-S", "127.0.0.1:8081", "-t", "`"$raiz\backend\public`"", "`"$raiz\backend\public\index.php`""

Write-Host "API em http://127.0.0.1:8081  |  Site em http://127.0.0.1:8080"
php -S 127.0.0.1:8080 -t "$raiz\frontend\public"
