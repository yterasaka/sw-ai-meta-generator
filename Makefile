# Shopware compatibility checks (see README "Compatibility tests").
#
#   make check                 all checks in the running dev container (compose.yaml)
#   make test|phpstan|admin-check|lifecycle   single check in the dev container
#   make compat SW=6.7.17.0    start a throw-away container for that Dockware tag and run all checks
#   make compat-all            make compat for every tag in .compat-versions
#
# Options: KEEP=1 keeps the compat container running, ADMIN_BUILD=1 also builds the administration.

SW ?= 6.7.16.2
CONTAINER ?= shopware
COMPAT_CONTAINER := shopware-compat
COMPAT_PROJECT := yukit-ai-meta-generator-compat
PLUGIN_DIR := /var/www/html/custom/plugins/YukiTAiMetaGenerator
COPY_EXCLUDES := --exclude=./.git --exclude=./.idea --exclude=./.claude --exclude=./.phpunit.cache --exclude=./.phpstan.cache
STEPS := $(if $(ADMIN_BUILD),lifecycle phpunit phpstan deprecations admin admin-build,)

COMPAT_COMPOSE = SHOPWARE_VERSION=$(SW) docker compose -p $(COMPAT_PROJECT) -f compose.compat.yaml

.PHONY: check test phpstan deprecations admin-check lifecycle compat compat-all compat-down

check:
	docker exec -w $(PLUGIN_DIR) $(CONTAINER) bash bin/compat-check.sh $(STEPS)

test:
	docker exec -w $(PLUGIN_DIR) $(CONTAINER) bash bin/compat-check.sh phpunit

phpstan:
	docker exec -w $(PLUGIN_DIR) $(CONTAINER) bash bin/compat-check.sh phpstan

deprecations:
	docker exec -w $(PLUGIN_DIR) $(CONTAINER) bash bin/compat-check.sh deprecations

admin-check:
	docker exec -w $(PLUGIN_DIR) $(CONTAINER) bash bin/compat-check.sh admin

lifecycle:
	docker exec -w $(PLUGIN_DIR) $(CONTAINER) bash bin/compat-check.sh lifecycle

compat:
	@echo ">>> Shopware compatibility check: dockware/shopware:$(SW)"
	$(COMPAT_COMPOSE) up -d --force-recreate
	@echo ">>> waiting for $(COMPAT_CONTAINER) to become healthy ..."
	@for i in $$(seq 1 120); do \
		status=$$(docker inspect -f '{{.State.Health.Status}}' $(COMPAT_CONTAINER) 2>/dev/null); \
		[ "$$status" = healthy ] && break; \
		sleep 5; \
	done; \
	[ "$$status" = healthy ] || { echo "container did not become healthy"; exit 1; }
	@echo ">>> copying plugin into $(COMPAT_CONTAINER) ..."
	tar $(COPY_EXCLUDES) -cf - . | docker exec -i -u root $(COMPAT_CONTAINER) \
		bash -c 'mkdir -p $(PLUGIN_DIR) && tar -xf - -C $(PLUGIN_DIR) && chown -R 33:33 $(PLUGIN_DIR)'
	@rc=0; \
	docker exec -w $(PLUGIN_DIR) $(COMPAT_CONTAINER) bash bin/compat-check.sh $(STEPS) || rc=$$?; \
	if [ -z "$(KEEP)" ]; then $(COMPAT_COMPOSE) down; fi; \
	if [ $$rc -eq 0 ]; then echo ">>> $(SW): COMPATIBLE"; else echo ">>> $(SW): NOT COMPATIBLE"; fi; \
	exit $$rc

compat-all:
	@failed=""; \
	for v in $$(grep -v '^\s*#' .compat-versions | grep -v '^\s*$$'); do \
		$(MAKE) --no-print-directory compat SW=$$v || failed="$$failed $$v"; \
	done; \
	echo; \
	if [ -n "$$failed" ]; then echo ">>> NOT COMPATIBLE:$$failed"; exit 1; fi; \
	echo ">>> all versions in .compat-versions are compatible"

compat-down:
	$(COMPAT_COMPOSE) down
