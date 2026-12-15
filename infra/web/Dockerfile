FROM node:24

ENV CI=true COREPACK_ENABLE_DOWNLOAD_PROMPT=0

RUN corepack enable

# The repository is mounted here by docker-compose.yml, so no source is copied.
WORKDIR /app

# Dependencies are installed at start, into the volumes that docker-compose.yml mounts.
CMD ["sh", "-ec", "pnpm install --frozen-lockfile --ignore-scripts --store-dir /pnpm-store --filter '@app/frontend...' && cd apps/frontend && exec node_modules/.bin/vite --host 0.0.0.0 --port 5173 --strictPort"]
