FROM node:22-alpine AS build
WORKDIR /app
COPY package.json ./
RUN npm install
COPY . .
RUN npm run build

FROM nginx:1.27-alpine
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY docker-entrypoint.d/40-upload-limit.sh /docker-entrypoint.d/40-upload-limit.sh
# Strip Windows line endings (a CRLF checkout breaks /bin/sh) and make the script executable.
RUN tr -d '\015' < /docker-entrypoint.d/40-upload-limit.sh > /tmp/limit.sh \
    && mv /tmp/limit.sh /docker-entrypoint.d/40-upload-limit.sh \
    && chmod +x /docker-entrypoint.d/40-upload-limit.sh
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 80
