FROM httpd:2.4-alpine

# Cache-Control: no-cache faz o navegador revalidar (ETag) a cada carga,
# então uma versão nova do JS/CSS aparece sem precisar de Ctrl+F5.
RUN sed -i 's/^#LoadModule headers_module/LoadModule headers_module/' conf/httpd.conf \
 && echo 'Header set Cache-Control "no-cache"' >> conf/httpd.conf

COPY public/ /usr/local/apache2/htdocs/
