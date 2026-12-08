#!/usr/bin/env bash
#
# Teste de fumaça (smoke test) do CRUD, sem depender de jq.
# Uso: ./scripts/smoke-test.sh
# Variáveis opcionais: API_URL (padrão http://localhost:8081),
#                      FRONTEND_URL (padrão http://localhost:8080)
#                      SMOKE_EMAIL / SMOKE_SENHA (padrão: o usuário da recepção do seed)

set -euo pipefail

API_URL="${API_URL:-http://localhost:8081}"
FRONTEND_URL="${FRONTEND_URL:-http://localhost:8080}"
SMOKE_EMAIL="${SMOKE_EMAIL:-recepcao@clinica.local}"
SMOKE_SENHA="${SMOKE_SENHA:-recepcao123}"

falhas=0

verificar_status() {
  local descricao="$1" esperado="$2" obtido="$3"

  if [ "$obtido" = "$esperado" ]; then
    printf '  [OK]   %s (HTTP %s)\n' "$descricao" "$obtido"
  else
    printf '  [FALHA] %s: esperado HTTP %s, obtido %s\n' "$descricao" "$esperado" "$obtido"
    falhas=$((falhas + 1))
  fi
}

calcular_digito() {
  local numeros="$1" peso=$((${#1} + 1)) soma=0 digito resto

  for ((indice = 0; indice < ${#numeros}; indice++)); do
    digito=${numeros:indice:1}
    soma=$((soma + digito * peso))
    peso=$((peso - 1))
  done

  resto=$((soma % 11))
  if [ "$resto" -lt 2 ]; then echo 0; else echo $((11 - resto)); fi
}

gerar_cpf_valido() {
  local base cpf
  base=$(printf '%09d' $((RANDOM * 32768 + RANDOM)) | cut -c1-9)
  cpf="${base}$(calcular_digito "$base")"
  cpf="${cpf}$(calcular_digito "$cpf")"
  echo "$cpf"
}

status_http() {
  curl -s -o /dev/null -w '%{http_code}' "$@"
}

echo "== 1. Health check da API =="
status=$(status_http "$API_URL/health")
verificar_status 'GET /health' '200' "$status"

echo "== 1b. Login (Etapa 6) =="
status=$(status_http "$API_URL/pacientes")
verificar_status 'GET /pacientes sem token' '401' "$status"
login=$(curl -s -X POST "$API_URL/login" -H 'Content-Type: application/json' \
  -d "{\"email\":\"$SMOKE_EMAIL\",\"senha\":\"$SMOKE_SENHA\"}")
TOKEN=$(printf '%s' "$login" | sed -n 's/.*"token":"\([0-9a-f]*\)".*/\1/p')
if [ -n "$TOKEN" ]; then
  printf '  [OK]   POST /login devolveu um token\n'
else
  printf '  [FALHA] POST /login não devolveu token: %s\n' "$login"
  exit 1
fi

# Daqui em diante todo pedido leva o token.
curl() { command curl -H "Authorization: Bearer $TOKEN" "$@"; }

echo "== 2. Frontend servido pelo Apache =="
status=$(status_http "$FRONTEND_URL/")
verificar_status 'GET / (frontend)' '200' "$status"
for pagina in agenda.html pacientes.html medicos.html; do
  status=$(status_http "$FRONTEND_URL/$pagina")
  verificar_status "GET /$pagina (frontend)" '200' "$status"
done
status=$(status_http "$FRONTEND_URL/js/app.js")
verificar_status 'GET /js/app.js (a página única saiu)' '404' "$status"
if curl -s "$FRONTEND_URL/pacientes.html" | grep -q 'form-paciente'; then
  printf '  [OK]   pacientes.html tem o formulário\n'
else
  printf '  [FALHA] pacientes.html sem o formulário (form-paciente)\n'
  falhas=$((falhas + 1))
fi
if curl -s "$FRONTEND_URL/js/api.js" | grep -q "'/pacientes'"; then
  printf '  [OK]   api.js servido chama /pacientes\n'
else
  printf '  [FALHA] api.js servido não chama /pacientes (versão antiga?)\n'
  falhas=$((falhas + 1))
fi

echo "== 3. CORS no preflight =="
cabecalho=$(curl -s -o /dev/null -D - -X OPTIONS "$API_URL/pacientes" \
  -H 'Origin: http://localhost:8080' \
  -H 'Access-Control-Request-Method: POST' | tr -d '\r' | grep -i '^access-control-allow-origin:' || true)
verificar_status 'Header Access-Control-Allow-Origin' \
  'access-control-allow-origin: http://localhost:8080' \
  "$(echo "$cabecalho" | tr '[:upper:]' '[:lower:]')"

echo "== 4. Cadastro (POST) =="
cpf=$(gerar_cpf_valido)
payload=$(printf '{"nome":"Maria da Silva","cpf":"%s","rg":"12.345.678-9","nome_genitora":"Ana da Silva","data_nascimento":"1985-03-20","telefone":"(31) 3456-7890","convenio":""}' "$cpf")

resposta=$(curl -s -w '\n%{http_code}' -X POST "$API_URL/pacientes" \
  -H 'Content-Type: application/json' -d "$payload")
status=$(echo "$resposta" | tail -n 1)
corpo=$(echo "$resposta" | sed '$d')
verificar_status 'POST /pacientes' '201' "$status"

id=$(printf '%s' "$corpo" | sed -n 's/.*"id":\([0-9]*\).*/\1/p')
if [ -n "$id" ]; then
  echo "  [OK]   id retornado: $id"
else
  echo "  [FALHA] resposta sem id: $corpo"
  falhas=$((falhas + 1))
  exit 1
fi

echo "== 5. CPF duplicado deve ser rejeitado =="
status=$(status_http -X POST "$API_URL/pacientes" -H 'Content-Type: application/json' -d "$payload")
verificar_status 'POST /pacientes (CPF repetido)' '422' "$status"

echo "== 6. CPF inválido deve ser rejeitado =="
status=$(status_http -X POST "$API_URL/pacientes" -H 'Content-Type: application/json' \
  -d '{"nome":"Joao Souza","cpf":"111.111.111-11","rg":"MG-1234567","nome_genitora":"Rita Souza","data_nascimento":"1985-03-20","telefone":"(31) 3456-7890"}')
verificar_status 'POST /pacientes (CPF inválido)' '422' "$status"

echo "== 7. Listagem e busca (GET) =="
status=$(status_http "$API_URL/pacientes")
verificar_status 'GET /pacientes' '200' "$status"

status=$(status_http "$API_URL/pacientes/$id")
verificar_status "GET /pacientes/$id" '200' "$status"

echo "== 8. Atualização (PUT) =="
atualizado=$(printf '{"nome":"Maria da Silva Santos","cpf":"%s","rg":"12.345.678-9","nome_genitora":"Ana da Silva","data_nascimento":"1985-03-20","telefone":"(31) 3456-7890","convenio":""}' "$cpf")
resposta=$(curl -s -w '\n%{http_code}' -X PUT "$API_URL/pacientes/$id" \
  -H 'Content-Type: application/json' -d "$atualizado")
status=$(echo "$resposta" | tail -n 1)
corpo=$(echo "$resposta" | sed '$d')
verificar_status "PUT /pacientes/$id" '200' "$status"

if printf '%s' "$corpo" | grep -q 'Maria da Silva Santos'; then
  echo '  [OK]   nome atualizado na resposta'
else
  echo "  [FALHA] nome não atualizado: $corpo"
  falhas=$((falhas + 1))
fi

status=$(status_http -X PUT "$API_URL/pacientes/$id" \
  -H 'Content-Type: application/json' -d "$atualizado")
verificar_status "PUT /pacientes/$id (mesmos dados)" '200' "$status"

status=$(status_http -X PUT "$API_URL/pacientes/999999" \
  -H 'Content-Type: application/json' -d "$atualizado")
verificar_status 'PUT /pacientes/999999 (id inexistente)' '404' "$status"

echo "== 9. Remoção (DELETE) =="
status=$(status_http -X DELETE "$API_URL/pacientes/$id")
verificar_status "DELETE /pacientes/$id" '204' "$status"

status=$(status_http -X DELETE "$API_URL/pacientes/$id")
verificar_status "DELETE /pacientes/$id (já removido)" '404' "$status"

status=$(status_http "$API_URL/pacientes/$id")
verificar_status "GET /pacientes/$id após exclusão" '404' "$status"

echo "== 10. Método não permitido (405 + Allow) =="
cabecalhos=$(curl -s -o /dev/null -D - -X PATCH "$API_URL/pacientes" \
  -H 'Content-Type: application/json' -d '{}' | tr -d '\r')
status=$(printf '%s\n' "$cabecalhos" | head -n 1 | awk '{print $2}')
verificar_status 'PATCH /pacientes' '405' "$status"

allow=$(printf '%s\n' "$cabecalhos" | grep -i '^allow:' | sed 's/^[Aa]llow: *//' || true)
if printf '%s' "$allow" | grep -q 'GET' && printf '%s' "$allow" | grep -q 'POST'; then
  echo "  [OK]   cabeçalho Allow: $allow"
else
  echo "  [FALHA] cabeçalho Allow ausente ou incompleto: $allow"
  falhas=$((falhas + 1))
fi

echo "== 11. Rota inexistente =="
status=$(status_http "$API_URL/nao-existe")
verificar_status 'GET /nao-existe' '404' "$status"

echo "== 12. Médicos =="
status=$(status_http "$API_URL/especialidades")
verificar_status 'GET /especialidades' '200' "$status"

crm=$(( (RANDOM * 32768 + RANDOM) % 9000000 + 1000000 ))
resposta=$(curl -s -w '\n%{http_code}' -X POST "$API_URL/medicos" \
  -H 'Content-Type: application/json' \
  -d "{\"nome\":\"Carlos Pereira\",\"crm_numero\":\"$crm\",\"crm_uf\":\"SP\",\"especialidade\":\"Cardiologia\"}")
status=$(echo "$resposta" | tail -n 1)
id_medico=$(echo "$resposta" | sed '$d' | sed -n 's/.*"id":\([0-9]*\).*/\1/p')
verificar_status 'POST /medicos' '201' "$status"

status=$(status_http "$API_URL/medicos?ativos=1")
verificar_status 'GET /medicos?ativos=1' '200' "$status"

status=$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "$API_URL/medicos/$id_medico")
verificar_status "DELETE /medicos/$id_medico" '204' "$status"

echo "== 13. Consultas (só leitura: nada é gravado no banco de demonstração) =="
status=$(status_http "$API_URL/consultas")
verificar_status 'GET /consultas' '200' "$status"

hoje=$(date +%F)
status=$(status_http "$API_URL/consultas?data=$hoje")
verificar_status "GET /consultas?data=$hoje" '200' "$status"

status=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API_URL/consultas" \
  -H 'Content-Type: application/json' -d '{}')
verificar_status 'POST /consultas {} (inválido)' '422' "$status"

status=$(curl -s -o /dev/null -w '%{http_code}' -X PATCH "$API_URL/consultas/999999/status" \
  -H 'Content-Type: application/json' -d '{"status":"cancelada"}')
verificar_status 'PATCH /consultas/999999/status (inexistente)' '404' "$status"

metodos=$(curl -s -o /dev/null -D - -X OPTIONS "$API_URL/consultas/1/status" \
  -H "Origin: $FRONTEND_URL" -H 'Access-Control-Request-Method: PATCH' | tr -d '\r' \
  | grep -i '^access-control-allow-methods:' || true)
if printf '%s' "$metodos" | grep -q 'PATCH'; then
  echo "  [OK]   preflight libera PATCH: $metodos"
else
  echo "  [FALHA] preflight sem PATCH em Access-Control-Allow-Methods: $metodos"
  falhas=$((falhas + 1))
fi

echo "== 14. Painel =="
painel=$(curl -s -w '\n%{http_code}' "$API_URL/painel")
status=${painel##*$'\n'}
verificar_status 'GET /painel' '200' "$status"

for chave in consultas_hoje aguardando realizadas_hoje taxa_faltas_mes total_pacientes agenda_hoje por_especialidade; do
  if printf '%s' "$painel" | grep -q "\"$chave\""; then
    echo "  [OK]   /painel traz \"$chave\""
  else
    echo "  [FALHA] /painel sem \"$chave\""
    falhas=$((falhas + 1))
  fi
done

if [ "$falhas" -gt 0 ]; then
  echo
  echo "Resultado: $falhas verificação(ões) com falha."
  exit 1
fi

echo
echo "Resultado: todas as verificações passaram."
