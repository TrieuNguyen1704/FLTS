#!/bin/sh
# Session S7: keep Nginx's request-body limit in step with the API upload limit (DOCUMENT_MAX_MB).
# The nginx image runs every script in /docker-entrypoint.d/ before it starts.
set -e
MB="${DOCUMENT_MAX_MB:-50}"
case "$MB" in
  ''|*[!0-9]*) echo "40-upload-limit: DOCUMENT_MAX_MB='$MB' is not a whole number, keeping the default" >&2; exit 0 ;;
esac
BODY=$((MB + 1))
sed -i "s/client_max_body_size [0-9]*m;/client_max_body_size ${BODY}m;/" /etc/nginx/conf.d/default.conf
echo "40-upload-limit: client_max_body_size ${BODY}m (upload limit ${MB} MB)"
