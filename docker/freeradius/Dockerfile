# FreeRADIUS 3.2 untuk molbe-billing — auth PPPoE pelanggan dari database MariaDB yang sama.
# Kredensial DB dibaca dari environment (RADIUS_DB_*), NAS dibaca dari tabel `nas` (dikelola
# lewat menu RADIUS → NAS / Router di aplikasi billing).
FROM freeradius/freeradius-server:latest-3.2

RUN apt-get update \
 && apt-get install -y --no-install-recommends mariadb-client \
 && rm -rf /var/lib/apt/lists/*

COPY sql.sed /tmp/sql.sed
RUN set -e; cd /etc/freeradius \
 && sed -i -f /tmp/sql.sed mods-available/sql \
 && ln -sf ../mods-available/sql mods-enabled/sql \
 && rm /tmp/sql.sed \
 && grep -q 'driver = "rlm_sql_${dialect}"' mods-available/sql \
 && grep -q 'read_clients = yes' mods-available/sql

COPY run.sh /usr/local/bin/run-freeradius.sh
RUN chmod +x /usr/local/bin/run-freeradius.sh

EXPOSE 1812/udp 1813/udp
ENTRYPOINT ["/usr/local/bin/run-freeradius.sh"]
