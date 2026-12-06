# Sobe o sistema no localhost sem Docker, usando o servidor embutido do PHP.
#   API (backend):  http://localhost:8081
#   Site (frontend): http://localhost:8080
# Uso: abra o PowerShell na pasta do projeto e rode  .\iniciar.ps1
# Para parar: feche a janela ou aperte Ctrl+C.

$raiz = $PSScriptRoot

# Cria o banco SQLite (backend/var/pessoas.sqlite) se ainda não existir.
php "$raiz\backend\bin\init-db.php"

# Backend em uma janela separada; o frontend fica nesta.
Start-Process php -ArgumentList "-S", "localhost:8081", "-t", "`"$raiz\backend\public`"", "`"$raiz\backend\public\index.php`""

Write-Host "API em http://localhost:8081  |  Site em http://localhost:8080"
php -S localhost:8080 -t "$raiz\frontend\public"
