.DEFAULT_GOAL := help

# Serialize direct Make recipes. The QA runner schedules independent workspaces.
.NOTPARALLEL:
export ALPHA_SMS_CHECKOUT_ID := $(shell pwd -P | cksum | cut -d' ' -f1)
PHP_IMAGES := 82 83 84 85 86
PHP_LANES := $(PHP_IMAGES) 82-psr7v1
DOCKER ?= docker
DOCKER_COMPOSE ?= $(DOCKER) compose
UID ?= $(shell id -u)
GID ?= $(shell id -g)
PYTHON ?= python3
QA_JOBS ?= 2
QA_MAKE_COMMAND ?= $(MAKE)
QA_VERBOSE = $(if $(filter 1 true yes,$(VERBOSE)),--verbose)
QA_RUNNER = $(PYTHON) -B tools/qa/runner.py --jobs "$(QA_JOBS)" --make-command "$(QA_MAKE_COMMAND)" $(QA_VERBOSE)
ARGS ?=

# Only the QA runner receives a separate command status.
QA_COMMAND = $(if $(QA_RESULT_FILE),sh tools/qa/run-command)
DOCKER_ENV = UID=$(UID) GID=$(GID)
COMPOSE = $(DOCKER_ENV) $(QA_COMMAND) $(DOCKER_COMPOSE)
QA_DOCKER_COMMAND = $(if $(QA_RESULT_FILE),$(QA_COMMAND) --docker-run)
QA_DOCKER_OPTIONS = $(if $(QA_RESULT_FILE),-e QA_DOCKER_DIAGNOSTIC=1 -e TINI_KILL_PROCESS_GROUP=1)
RUN = $(DOCKER_ENV) $(QA_DOCKER_COMMAND) $(DOCKER_COMPOSE) run --pull never --rm --no-deps $(QA_DOCKER_OPTIONS)
INSTALL_RUN = ALPHA_SMS_DOCKER_NETWORK=bridge $(RUN)
COMPOSER_OPTIONS := --no-interaction --no-progress --prefer-dist

help: ## Show targets (PHP images: 82, 83, 84, 85, 86; extra dependency lane: 82-psr7v1).
	@awk -F ' *## *' '/^[a-zA-Z0-9][a-zA-Z0-9_-]*:.*##/ { \
		split($$1, target, ":"); printf "%-32s %s\n", target[1], $$2 \
	} /^\$$\(addprefix .*\): .*-php%:.*##/ { \
		split($$1, target, ":"); sub(/%/, "<version>", target[2]); sub(/^ +/, "", target[2]); \
		printf "%-32s %s\n", target[2], $$2 \
	}' $(MAKEFILE_LIST)

setup: ## Build images and install dependencies for all runtime and PSR-7 lanes.
	$(MAKE) build
	$(MAKE) install

validate: ## Validate Compose, Composer metadata, and installed dependency platforms.
	@exec $(QA_RUNNER) --suite validate

lint: ## Check PHP syntax on the five PHP images, plus style and static analysis on PHP 8.2.
	@exec $(QA_RUNNER) --suite lint

test: ## Run PHPUnit on all six lanes and the host QA runner tests.
	@exec $(QA_RUNNER) --suite test

check: test ## Alias for test.

qa: ## Run bounded keep-going diagnostics and preserve raw logs.
	@exec $(QA_RUNNER)

build: $(addprefix build-php,$(PHP_IMAGES)) ## Build the five PHP CLI images.

build-pull: ## Refresh base images and rebuild the PHP CLI images.
	$(COMPOSE) build --pull $(addprefix php,$(PHP_IMAGES))

install: $(addprefix install-php,$(PHP_LANES)) ## Install dependencies while preserving each lane's lock.

validate-compose: ## Validate the Compose model without printing configuration.
	$(COMPOSE) config --quiet

phpcs: require-image-php82 ## Check owned PHP code against the configured coding standard on PHP 8.2.
	$(RUN) -T php82 sh tools/php-quality/phpcs --standard=PSR12 src tests

phpstan: require-image-php82 ## Run static analysis on PHP 8.2.
	$(RUN) -T php82 sh tools/php-quality/phpstan

test-qa-runner: ## Test host QA scheduling, logs, and shutdown behavior.
	$(QA_COMMAND) $(PYTHON) -B -m unittest discover -s tools/qa/tests -v

shell: shell-php82 ## Open the primary runtime shell in disposable /work. Edit sources on the host.

clean: ## Remove only the owned QA latest artifacts under its lock.
	@$(PYTHON) -B tools/qa/runner.py --clean

$(addprefix build-php,$(PHP_IMAGES)): build-php%: ## Build the selected PHP CLI image.
	$(COMPOSE) build php$*

$(addprefix install-php,$(PHP_LANES)): install-php%: require-image-php% ## Install dependencies.
	$(INSTALL_RUN) -T php$* sh -ec 'if [ "$$1" = 82-psr7v1 ] && [ ! -f composer.lock ]; then \
		exec composer update --with psr/http-message:1.1 $(COMPOSER_OPTIONS); fi; \
		exec composer install $(COMPOSER_OPTIONS)' sh $*

$(addprefix update-php,$(PHP_LANES)): update-php%: require-image-php% ## Refresh dependencies in the selected workspace.
	$(INSTALL_RUN) -T php$* composer update $(if $(filter 82-psr7v1,$*),--with psr/http-message:1.1) $(COMPOSER_OPTIONS)

$(addprefix validate-composer-php,$(PHP_LANES)): validate-composer-php%: require-image-php% ## Check metadata and lock.
	$(RUN) -T php$* composer validate --strict

$(addprefix validate-platform-php,$(PHP_LANES)): validate-platform-php%: require-image-php% ## Check installed platform.
	$(RUN) -T php$* sh -c 'test -f vendor/autoload.php || { echo "Run make install-php$* first." >&2; exit 2; }; \
		exec sh tools/php-quality/platform $*'

$(addprefix lint-php,$(PHP_IMAGES)): lint-php%: require-image-php% ## Parse owned PHP files in the selected image.
	$(RUN) -T php$* php-lint

$(addprefix test-php,$(PHP_LANES)): test-php%: require-image-php% ## Run PHPUnit in the selected runtime (accepts ARGS).
	$(RUN) -T php$* sh tools/php-quality/phpunit $* $(ARGS)

$(addprefix shell-php,$(PHP_LANES)): shell-php%: require-image-php% ## Open the selected runtime shell in disposable /work. Edit sources on the host.
	@echo "Source edits in /work are discarded on the next container run. Edit sources on the host." >&2
	$(RUN) php$* bash

$(addprefix require-image-php,$(PHP_LANES)): require-image-php%:
	@image=$$($(DOCKER_ENV) $(DOCKER_COMPOSE) config --images php$*) && test -n "$$image" || { \
		echo "Could not resolve the Compose image for php$*." >&2; exit 2; }; \
	$(DOCKER) image inspect "$$image" >/dev/null 2>&1 || { \
		echo "Image for php$* unavailable; run make build-php$(patsubst %-psr7v1,%,$*) or make setup first." >&2; exit 2; }

.PHONY: help setup validate lint test check qa build build-pull install validate-compose
.PHONY: phpcs phpstan test-qa-runner shell clean
.PHONY: $(addprefix build-php,$(PHP_IMAGES)) $(addprefix lint-php,$(PHP_IMAGES))
.PHONY: $(foreach task,install update validate-composer validate-platform test shell require-image, \
	$(addprefix $(task)-php,$(PHP_LANES)))
