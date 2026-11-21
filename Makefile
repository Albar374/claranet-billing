.PHONY: help install build up down restart logs key migrate fresh artisan sh ps seed update update-button
help:
	@echo "Target: install build up down restart logs key migrate fresh artisan sh ps seed update update-button"
install:       ## Install satu perintah (siapkan .env + secret, build & up semua service)
	bash install.sh
update:        ## Update sekarang dari GitHub (git pull + rebuild billing & myasistant)
	bash update.sh --now
update-button: ## Aktifkan tombol Update di UI (watcher host; TIDAK ada update terjadwal)
	bash update.sh --enable-button
build:        ## Build image
	docker compose build --pull
up:           ## Jalankan service inti
	docker compose up -d
down:         ## Hentikan service (volume tetap)
	docker compose down
restart:
	docker compose restart
logs:         ## Ikuti log app
	docker compose logs -f app
ps:
	docker compose ps
key:          ## Cetak APP_KEY baru
	docker compose run --rm --entrypoint php app artisan key:generate --show
migrate:      ## Migrasi manual
	docker compose exec -u www-data app php artisan migrate --force
seed:         ## Seed database
	docker compose exec -u www-data app php artisan db:seed --force
fresh:        ## HATI-HATI: migrate:fresh (hapus semua data)
	docker compose exec -u www-data app php artisan migrate:fresh --seed --force
artisan:      ## make artisan c="route:list"
	docker compose exec -u www-data app php artisan $(c)
sh:           ## Shell ke container app
	docker compose exec app sh
radius-init:  ## Buat DB+user+skema FreeRADIUS pada DB yang SUDAH ada (idempoten)
	docker compose exec -T db bash -lc 'bash /docker-entrypoint-initdb.d/02-create-radius.sh'
radius-logs:  ## Ikuti log FreeRADIUS
	docker compose logs -f radius
