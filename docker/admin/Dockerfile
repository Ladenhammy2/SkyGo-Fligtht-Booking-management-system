# SkyGo admin SPA — production image (Vite build → nginx static).

FROM node:24-alpine AS build
RUN corepack enable
WORKDIR /app
COPY package.json pnpm-workspace.yaml pnpm-lock.yaml ./
COPY packages/ ./packages/
COPY apps/admin/package.json ./apps/admin/
RUN pnpm install --frozen-lockfile
COPY apps/admin/ ./apps/admin/
RUN pnpm --filter @skygo/admin build

FROM nginx:1.27-alpine AS runtime
COPY docker/nginx/admin.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/apps/admin/dist /usr/share/nginx/html
EXPOSE 80
