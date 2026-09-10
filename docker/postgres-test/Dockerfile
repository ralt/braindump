FROM postgres:16.14-bookworm@sha256:64154d0babcb1741988719e703419af0382b19953706149f9872fbd0f438efa8
RUN apt-get update \
    && apt-get install -y --no-install-recommends postgresql-16-pgtap=1.3.4-1.pgdg12+1 postgresql-16-plpgsql-check=2.10.9-1.pgdg12+1 libtap-parser-sourcehandler-pgtap-perl=3.37-1.pgdg120+1 \
    && rm -rf /var/lib/apt/lists/*
COPY init.sql /docker-entrypoint-initdb.d/00-test.sql
COPY roles.sql /docker-entrypoint-initdb.d/01-roles.sql
