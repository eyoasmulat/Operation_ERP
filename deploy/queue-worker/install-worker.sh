#!/usr/bin/env bash
#
# Operation ERP — background process supervisor: installer / status / uninstaller.
#
#   deploy/queue-worker/install-worker.sh                 detect mode + install
#   deploy/queue-worker/install-worker.sh install --mode=cron
#   deploy/queue-worker/install-worker.sh status
#   deploy/queue-worker/install-worker.sh uninstall
#
# Why this exists: PHP starts neither of the two background processes the ERP
# needs, and both fail silently when absent — no error, the feature simply
# never fires.
#
#   1. queue worker   — reads the `jobs` table. ::dispatch() only writes a
#                       row; without a worker, asynchronous export jobs,
#                       queued notifications and outbound emails sit
#                       unprocessed.
#   2. scheduler      — reads routes/console.php. Nothing executes those
#                       declarations by itself, so recurring task generation,
#                       ticket SLA checks, workflow escalations, follow-up
#                       reminders, audit alert evaluations, and export pruning
#                       simply never run without it.
#
# This script installs BOTH under whatever supervisor the host actually runs,
# so the same files work on a developer laptop and on the deployed machine.
# Handling only the worker is worse than handling neither: it reports success
# while half the background work stays dead, and the green status removes
# the suspicion that would prompt a check.
#
# The three supervisors are NOT interchangeable, so the two processes are not
# run identically in each. Two of them own a long-lived process; one of them
# only starts things:
#
#   system / user / supervisor
#       own the process and restart it. Worker: queue:work --max-time=3600,
#       recycled hourly by its own manager. Scheduler: schedule:work, which
#       loops forever until told to stop.
#
#   cron
#       owns nothing. It gets one BOUNDED run per tick — queue:work
#       --max-time=50, inside the 60s window — and Laravel's conventional
#       schedule:run, which exits. Putting a never-ending schedule:work
#       under cron would mean the first tick holds the flock forever and
#       nothing supervises it: a wedged scheduler would simply stop firing
#       with no alarm and no restart.
#
# An install that stops halfway is worse than one that never started, so
# every target file is registered before it is written and any non-zero exit
# during install rolls the host back to its pre-install state. After
# starting, each service is checked for an ACTIVE state rather than trusted
# because the start command returned 0.
#
# Auto-detection order (first match wins):
#   1. system      systemd system unit   — root or passwordless sudo available
#   2. user        systemd --user unit   — only if lingering can be enabled,
#                                          so the processes survive logout
#   3. supervisor  supervisor program    — supervisorctl present
#   4. cron        one crontab line each — flock-guarded against overlap
#
# Removing anything this script installed:
#   deploy/queue-worker/install-worker.sh uninstall
#   (a unit that will not stop is left in place, never deleted from under a
#    running process)
#
# Unusual hosts (or a test run) can relocate where units are written:
#   OPERATION_ERP_SYSTEMD_DIR     default /etc/systemd/system
#   OPERATION_ERP_SUPERVISOR_DIR  default /etc/supervisor/conf.d
#
# NOTE: installing this does not prove the two processes are *running*
# afterwards. Reboot with lingering disabled, a stopped cron daemon or a
# permission error all leave it installed and dead. Always run `status`.

set -euo pipefail

# ---------------------------------------------------------------- arguments
CMD="install"
MODE="auto"

for arg in "$@"; do
    case "$arg" in
        install|uninstall|status) CMD="$arg" ;;
        --mode=*) MODE="${arg#--mode=}" ;;
        -h|--help) sed -n '2,/^set -euo pipefail/p' "$0" | sed '$d'; exit 0 ;;
        *) echo "Unknown argument: $arg" >&2; exit 2 ;;
    esac
done

# ------------------------------------------------------------------ paths
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_PATH="$(cd "$SCRIPT_DIR/../.." && pwd)"
PHP_BIN="$(command -v php || true)"
RUN_USER="$(stat -c %U "$PROJECT_PATH" 2>/dev/null || true)"

# Both processes are installed, so every name below comes in a pair.
WORKER_NAME="operation-erp-worker.service"
SCHEDULER_NAME="operation-erp-scheduler.service"
UNIT_TEMPLATE="$SCRIPT_DIR/operation-erp-worker.service"
SUPERVISOR_CONF="$SCRIPT_DIR/operation-erp-worker.supervisor.conf"
SUPERVISOR_TARGET_DIR="${OPERATION_ERP_SUPERVISOR_DIR:-/etc/supervisor/conf.d}"
WORKER_SUPERVISOR_TARGET="$SUPERVISOR_TARGET_DIR/operation-erp-worker.conf"
SCHEDULER_SUPERVISOR_TARGET="$SUPERVISOR_TARGET_DIR/operation-erp-scheduler.conf"
SYSTEMD_TARGET_DIR="${OPERATION_ERP_SYSTEMD_DIR:-/etc/systemd/system}"
WORKER_SYSTEMD_TARGET="$SYSTEMD_TARGET_DIR/$WORKER_NAME"
SCHEDULER_SYSTEMD_TARGET="$SYSTEMD_TARGET_DIR/$SCHEDULER_NAME"
USER_UNIT_DIR="$HOME/.config/systemd/user"
WORKER_USER_TARGET="$USER_UNIT_DIR/$WORKER_NAME"
SCHEDULER_USER_TARGET="$USER_UNIT_DIR/$SCHEDULER_NAME"

# A separate marker per line, so uninstall can remove exactly what was
# installed without disturbing the operator's own crontab entries — including
# a hand-written `schedule:run` line, which must be left alone.
WORKER_CRON_MARKER="operation-erp-queue-worker"
SCHEDULER_CRON_MARKER="operation-erp-scheduler"
LOCK_DIR="$PROJECT_PATH/storage/framework"
WORKER_LOCK="$LOCK_DIR/queue-worker.lock"
SCHEDULER_LOCK="$LOCK_DIR/scheduler.lock"
WORKER_LOG="$PROJECT_PATH/storage/logs/queue-worker.log"
SCHEDULER_LOG="$PROJECT_PATH/storage/logs/scheduler.log"

# Commands differ by supervisor — see the header. The persistent modes hand
# restart policy to their manager; cron has no policy to hand it to, so
# every invocation must end by itself.
WORKER_COMMAND="artisan queue:work --tries=3 --backoff=30 --sleep=1 --max-time=3600"
SCHEDULER_COMMAND="artisan schedule:work"

# Cron-only variants. 50s is deliberately under the 60s tick: a cron run
# that outlived its tick would hold the flock and turn cron into a bad
# imitation of a process manager. schedule:run is Laravel's own
# once-per-minute entry point and exits when the tick is done.
CRON_WORKER_COMMAND="artisan queue:work --tries=3 --backoff=30 --sleep=1 --max-time=50"
CRON_SCHEDULER_COMMAND="artisan schedule:run"

# --------------------------------------------------------------- utilities
say() { printf '  %s\n' "$*"; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

# Escape a value used on the replacement side of sed's s||| substitution.
# | is the delimiter because paths are full of /; a path also carrying an
# &, \ or | would otherwise be silently rewritten into a different path and
# the resulting unit would point somewhere that does not exist.
sed_escape() { printf '%s' "$1" | sed -e 's/[\\|&]/\\&/g'; }

# ---------------------------------------------------------------- preflight
# Fail before writing anything, rather than generating a configuration that
# parses into the wrong thing. systemd expands % as a specifier and
# supervisor interpolates %(name)s, and neither can be escaped safely here
# (the escape rules differ), so a path containing one is refused outright.
[ -n "$PHP_BIN" ] || die "php not found on PATH"
[ -f "$PROJECT_PATH/artisan" ] || die "artisan not found under $PROJECT_PATH"
[ -n "$RUN_USER" ] || die "cannot determine the owner of $PROJECT_PATH"

case "$PROJECT_PATH:$PHP_BIN" in
    *%*) die "path contains '%': systemd and supervisor would expand it, not pass it through. Move the project." ;;
esac

# Substitute the placeholders. WANTED_BY, USER_DIRECTIVE, DESCRIPTION,
# COMMAND and SYSLOG_ID are set by the caller: the two managers want
# different [Install] targets, and the two processes differ in everything
# else about their identity.
# Every placeholder gets a default so that a caller which does not care about
# one of them — supervisor has no Description= or SyslogIdentifier=, for
# instance — cannot trip `set -u` halfway through an install.
render() {
    local template="$1"
    sed -e "s|{{PROJECT_PATH}}|$(sed_escape "$PROJECT_PATH")|g" \
        -e "s|{{PHP_BIN}}|$(sed_escape "$PHP_BIN")|g" \
        -e "s|{{RUN_USER}}|$(sed_escape "$RUN_USER")|g" \
        -e "s|{{LOG}}|$(sed_escape "${LOG_PATH:-}")|g" \
        -e "s|{{PROGRAM}}|$(sed_escape "${PROGRAM_NAME:-}")|g" \
        -e "s|{{DESCRIPTION}}|$(sed_escape "${DESCRIPTION:-}")|g" \
        -e "s|{{COMMAND}}|$(sed_escape "${COMMAND:-}")|g" \
        -e "s|{{SYSLOG_ID}}|$(sed_escape "${SYSLOG_ID:-}")|g" \
        -e "s|{{WANTED_BY}}|$(sed_escape "${WANTED_BY:-multi-user.target}")|g" \
        -e "s|{{USER_DIRECTIVE}}|$(sed_escape "${USER_DIRECTIVE:-User=$RUN_USER}")|g" \
        "$template"
}

run_as_root() {
    if [ "${EUID:-$(id -u)}" -eq 0 ]; then
        "$@"
    else
        sudo "$@"
    fi
}

have_systemd()      { command -v systemctl >/dev/null 2>&1; }
have_passwordless()  { [ "${EUID:-$(id -u)}" -eq 0 ] || sudo -n true 2>/dev/null; }
have_user_bus()      { systemctl --user is-system-running >/dev/null 2>&1; }
have_supervisor()    { command -v supervisorctl >/dev/null 2>&1 && [ -d "$SUPERVISOR_TARGET_DIR" ]; }
have_cron()          { command -v crontab >/dev/null 2>&1; }
have_flock()         { command -v flock >/dev/null 2>&1; }

linger_enabled() {
    [ "$(loginctl show-user "$RUN_USER" -p Linger --value 2>/dev/null || echo no)" = "yes" ]
}

# The live crontab with comments removed. Comment lines are dropped before
# any matching so that a remark like "# I run queue:work by hand here" is
# never mistaken for a working scheduler, and so that a quoted path in our
# own line still matches `artisan schedule:run` as written.
cron_active_lines() { printf '%s\n' "$1" | grep -v '^[[:space:]]*#'; }

# ---------------------------------------------------------------- rollback
# Register every file before overwriting it, remember which ones did not
# exist, and put them all back if install exits non-zero. Without this a
# scheduler that fails to start leaves its worker running — exactly the
# half-installed state that reads as success later.
RB_ACTIVE=0
RB_STASH=""
RB_TARGET=()
RB_EXISTED=()
RB_BACKUP=()
RB_SCOPE=()
RB_OWNER=()
RB_MODE=()
RB_CREATED_UNITS=()   # scope|name — units this run brought into existence
RB_PRIOR_UNITS=()     # scope|name|active|inactive — pre-install service state
RB_CRON_TOUCHED=0
RB_CRON_UNTOUCHED=""
# Which managers must be reloaded once files are back. Tracked separately
# from "created units" on purpose: a re-install overwrites files that all
# pre-existed, creates nothing, and still leaves the manager holding the
# new configuration until someone reloads it.
RB_NEED_SYSTEMD=0
RB_NEED_USER=0
RB_NEED_SUPERVISOR=0

# Rollback must never block on a password prompt nobody may be able to
# answer — install already required passwordless sudo (have_passwordless),
# so `sudo -n` fails at exactly the moment privilege has been lost, and we
# can report that instead of hanging.
root_run() {
    if [ "${EUID:-$(id -u)}" -eq 0 ]; then "$@"; else sudo -n "$@"; fi
}

# Restore one file: plain attempt first, escalate only if denied. User-mode
# targets live in $HOME and must never cause a sudo prompt; system and
# supervisor targets are root-owned and can only be written with privilege —
# which is the whole point of this fix, since install wrote them that way.
put_file() {   # src dest owner mode
    local src="$1" dest="$2" owner="$3" mode="$4"
    if ! cp "$src" "$dest" 2>/dev/null; then
        root_run cp "$src" "$dest" 2>/dev/null || return 1
    fi
    # Owner and mode are re-applied from values recorded at register time.
    # The stash itself cannot carry them: cp made by a normal user cannot
    # preserve a root-owned file's ownership, so it lands as that user.
    if [ -n "$owner" ]; then
        { chown "$owner" "$dest" 2>/dev/null || root_run chown "$owner" "$dest" 2>/dev/null; } || true
    fi
    if [ -n "$mode" ]; then
        { chmod "$mode" "$dest" 2>/dev/null || root_run chmod "$mode" "$dest" 2>/dev/null; } || true
    fi
}

take_file() {  # dest
    rm -f "$1" 2>/dev/null || root_run rm -f "$1" 2>/dev/null
}

# $1 = scope (system|user|supervisor), $2 = path
register_target() {
    local scope="${1:-}" t="${2:-}" backup=""
    if [ -e "$t" ]; then
        [ -n "$RB_STASH" ] || RB_STASH="$(mktemp -d)"
        backup="$RB_STASH/$(printf '%s' "$t" | tr '/' '_')"
        # Refuse to overwrite anything we cannot first back up: aborting
        # here, before the write, is the cheapest failure to recover from.
        cp "$t" "$backup" 2>/dev/null || root_run cp "$t" "$backup" 2>/dev/null \
            || { printf 'ERROR: cannot back up %s — refusing to overwrite it\n' "$t" >&2; return 1; }
        RB_OWNER+=("$(stat -c '%u:%g' "$t" 2>/dev/null || echo 0:0)")
        RB_MODE+=("$(stat -c '%a' "$t" 2>/dev/null || echo 644)")
        RB_EXISTED+=(1)
    else
        RB_OWNER+=("")
        RB_MODE+=("")
        RB_EXISTED+=(0)
    fi
    RB_TARGET+=("$t")
    RB_BACKUP+=("$backup")
    RB_SCOPE+=("$scope")
    case "$scope" in
        system)     RB_NEED_SYSTEMD=1 ;;
        user)       RB_NEED_USER=1 ;;
        supervisor) RB_NEED_SUPERVISOR=1 ;;
    esac
}

# unit_action <scope> <args...> — best effort, silent on failure
unit_action() {
    local scope="$1"; shift
    case "$scope" in
        system)     root_run systemctl "$@" 2>/dev/null ;;
        user)       systemctl --user "$@" 2>/dev/null ;;
        supervisor) root_run supervisorctl "$@" 2>/dev/null ;;
        *)          return 1 ;;
    esac
}

rollback() {
    local rc="$1" i entry scope name was fails=0
    RB_ACTIVE=0   # a failure inside rollback must not re-enter it
    printf '\n' >&2
    say "INSTALL FAILED (exit $rc) — undoing this run."

    if [ "${#RB_TARGET[@]}" -eq 0 ] && [ "${#RB_CREATED_UNITS[@]}" -eq 0 ] \
        && [ "${#RB_PRIOR_UNITS[@]}" -eq 0 ] && [ "$RB_CRON_TOUCHED" != "1" ]; then
        say "nothing had been written yet — nothing to undo."
        return 0
    fi

    # 1. Files back where they were, with the ownership they arrived with.
    [ "${#RB_TARGET[@]}" -eq 0 ] || for i in "${!RB_TARGET[@]}"; do
        if [ "${RB_EXISTED[$i]}" = "1" ] && [ -n "${RB_BACKUP[$i]}" ] && [ -f "${RB_BACKUP[$i]}" ]; then
            if put_file "${RB_BACKUP[$i]}" "${RB_TARGET[$i]}" "${RB_OWNER[$i]}" "${RB_MODE[$i]}"; then
                say "restored: ${RB_TARGET[$i]}"
            else
                say "FAILED  : could not restore ${RB_TARGET[$i]}"
                fails=$((fails + 1))
            fi
        else
            if take_file "${RB_TARGET[$i]}"; then
                say "removed : ${RB_TARGET[$i]}"
            else
                say "FAILED  : could not remove ${RB_TARGET[$i]}"
                fails=$((fails + 1))
            fi
        fi
    done

    # 2. Reload every manager whose configuration changed — unconditionally,
    #    whether or not this run created anything. The old file on disk is
    #    meaningless to the manager until it is read again.
    if [ "$RB_NEED_SYSTEMD" = "1" ]; then
        if root_run systemctl daemon-reload 2>/dev/null; then
            say "reloaded: systemd (system)"
        else
            say "FAILED  : systemctl daemon-reload"
            fails=$((fails + 1))
        fi
    fi
    if [ "$RB_NEED_USER" = "1" ]; then
        if systemctl --user daemon-reload 2>/dev/null; then
            say "reloaded: systemd (user)"
        else
            say "FAILED  : systemctl --user daemon-reload"
            fails=$((fails + 1))
        fi
    fi
    if [ "$RB_NEED_SUPERVISOR" = "1" ] && have_supervisor; then
        # reread+update both stops programs whose conf disappeared and
        # restarts ones whose conf came back, so supervisor reconciles
        # itself here — provided the commands actually succeed.
        if root_run supervisorctl reread >/dev/null 2>&1 && root_run supervisorctl update >/dev/null 2>&1; then
            say "reloaded: supervisor"
        else
            say "FAILED  : supervisorctl reread/update"
            fails=$((fails + 1))
        fi
    fi

    # 3. Service state. Units this run created are stopped and disabled;
    #    units that were already there are returned to the state they were
    #    in BEFORE us, because `enable --now` may have started one.
    if [ "${#RB_CREATED_UNITS[@]}" -gt 0 ]; then
        for entry in "${RB_CREATED_UNITS[@]}"; do
            scope="${entry%%|*}"
            name="${entry#*|}"
            if unit_action "$scope" disable --now "$name"; then
                say "stopped : $name (did not exist before this run)"
            else
                say "FAILED  : could not stop $name"
                fails=$((fails + 1))
            fi
        done
    fi
    if [ "${#RB_PRIOR_UNITS[@]}" -gt 0 ]; then
        for entry in "${RB_PRIOR_UNITS[@]}"; do
            IFS='|' read -r scope name was <<< "$entry"
            if [ "$was" = "active" ]; then
                # Running before us and still running: `enable --now` does
                # not restart an active unit, so it never saw our file.
                if unit_action "$scope" start "$name"; then
                    say "kept    : $name (was active before)"
                else
                    say "FAILED  : could not ensure $name is running"
                    fails=$((fails + 1))
                fi
            else
                # We started it; it was not running before.
                if unit_action "$scope" stop "$name"; then
                    say "stopped : $name (was inactive before)"
                else
                    say "FAILED  : could not stop $name"
                    fails=$((fails + 1))
                fi
            fi
        done
    fi

    # 4. Crontab, verbatim.
    if [ "$RB_CRON_TOUCHED" = "1" ]; then
        if { printf '%s\n' "$RB_CRON_UNTOUCHED"; } | crontab - 2>/dev/null; then
            say "restored: crontab as it was before this run"
        else
            say "FAILED  : could not restore the previous crontab (check crontab -l)"
            fails=$((fails + 1))
        fi
    fi

    [ -z "$RB_STASH" ] || rm -rf "$RB_STASH"

    # Reported honestly: a partial rollback must not read as a clean one.
    if [ "$fails" -eq 0 ]; then
        say "The host is back to its pre-install state. Nothing was left half-installed."
    else
        say "ROLLBACK INCOMPLETE — $fails operation(s) failed, listed above."
        say "Inspect every FAILED line, then run: $0 status"
    fi
}

on_exit() {
    local rc=$?
    if [ "$RB_ACTIVE" = "1" ] && [ "$rc" -ne 0 ]; then
        rollback "$rc"
    fi
}
trap on_exit EXIT

# ---------------------------------------------------------------- detection
# $1 = live (default) | readonly.
# `live` may enable lingering, because a --user unit that stops at logout is
# no use and enabling it is what the install is for. `status` must never
# change the machine it is reporting on, so it passes readonly and gets a
# plain answer instead of a side effect.
detect_mode() {
    local effect="${1:-live}"
    case "$MODE" in
        system|user|supervisor|cron) echo "$MODE"; return ;;
        auto) ;;
        *) die "unknown mode: $MODE (use system|user|supervisor|cron|auto)" ;;
    esac

    if have_systemd && have_passwordless; then
        echo system
    elif have_systemd && have_user_bus && {
        linger_enabled || { [ "$effect" = "live" ] && loginctl enable-linger "$RUN_USER" 2>/dev/null; }
    }; then
        echo user
    elif have_systemd && have_user_bus && [ "$effect" = "readonly" ]; then
        # This is what a live run would pick, since enabling lingering is
        # part of that run — say so instead of quietly reporting cron.
        echo "user (install would enable lingering)"
    elif have_supervisor && have_passwordless; then
        echo supervisor
    elif have_cron; then
        echo cron
    else
        die "no systemd, no supervisor, no crontab — nothing to supervise with"
    fi
}

# ------------------------------------------------------------ installation
# systemd --system and systemd --user differ in exactly five things: the
# command prefix, the [Install] target, whether User= may appear, which
# wants-symlink directory may hold a stale link, and whether writing the
# unit needs sudo. One function keeps them from drifting apart.
install_systemd() {
    local scope="$1"
    local -a SC=()
    local -a CP=()
    local pair name description command syslog_id target tmp wt st sc_show prior_state

    have_systemd || die "systemctl not available"
    if [ "$scope" = "system" ]; then
        have_passwordless || die "system mode needs root or passwordless sudo (try --mode=cron)"
        SC=(run_as_root systemctl)
        CP=(run_as_root cp)
        # What an operator would type themselves, not our wrapper's name.
        sc_show="sudo systemctl"
        WANTED_BY="multi-user.target"
        USER_DIRECTIVE="User=$RUN_USER"
        wt="$WORKER_SYSTEMD_TARGET"
        st="$SCHEDULER_SYSTEMD_TARGET"
    else
        have_user_bus || die "no user systemd bus (no session?) — try --mode=cron"
        # A user manager has no multi-user.target; default.target is what a
        # --user unit must be wanted by to start at login.
        SC=(systemctl --user)
        CP=(cp)
        sc_show="systemctl --user"
        WANTED_BY="default.target"
        # User= must not appear in a --user unit: the manager is
        # unprivileged and rejects it with exit 216/GROUP, leaving the unit
        # in auto-restart forever.
        USER_DIRECTIVE="# User= omitted: a --user unit always runs as the session user."
        mkdir -p "$USER_UNIT_DIR"
        wt="$WORKER_USER_TARGET"
        st="$SCHEDULER_USER_TARGET"
    fi

    local verify_dir
    verify_dir="$(mktemp -d)"

    for pair in \
        "$WORKER_NAME|Operation ERP queue worker (Laravel database queue)|$WORKER_COMMAND|operation-erp-worker|$wt" \
        "$SCHEDULER_NAME|Operation ERP scheduler (Laravel console scheduler)|$SCHEDULER_COMMAND|operation-erp-scheduler|$st"
    do
        IFS='|' read -r name description command syslog_id target <<< "$pair"
        PROGRAM_NAME="$name"
        DESCRIPTION="$description"
        COMMAND="$command"
        SYSLOG_ID="$syslog_id"
        LOG_PATH="$WORKER_LOG"
        [ "$name" = "$SCHEDULER_NAME" ] && LOG_PATH="$SCHEDULER_LOG"

        if [ -e "$target" ]; then
            # Record what the unit was doing BEFORE us: `enable --now` will
            # not restart an already-active unit but will start an inactive
            # one, and rollback has to put back the state it found.
            prior_state="$scope|$name|inactive"
            if "${SC[@]}" is-active --quiet "$name" 2>/dev/null; then
                prior_state="$scope|$name|active"
            fi
            RB_PRIOR_UNITS+=("$prior_state")
        else
            RB_CREATED_UNITS+=("$scope|$name")
        fi
        register_target "$scope" "$target"

        if [ "$scope" = "user" ]; then
            # Clear any wants symlink left by an earlier render with the
            # wrong target, so re-installing is idempotent.
            rm -f "$USER_UNIT_DIR/multi-user.target.wants/$name" \
                  "$USER_UNIT_DIR/default.target.wants/$name"
        fi

        # Verify against the real unit name, not a random mktemp name:
        # systemd-analyze only understands the file if it is called what the
        # unit will be called.
        tmp="$verify_dir/$name"
        render "$UNIT_TEMPLATE" > "$tmp"
        if command -v systemd-analyze >/dev/null 2>&1; then
            systemd-analyze verify "$tmp" >/dev/null 2>&1 || say "note: systemd-analyze reported a problem with $name"
        fi

        "${CP[@]}" "$tmp" "$target"
        say "installed: $target"
    done
    rm -rf "$verify_dir"

    "${SC[@]}" daemon-reload
    for name in "$WORKER_NAME" "$SCHEDULER_NAME"; do
        "${SC[@]}" enable --now "$name"
    done

    # enable --now returning 0 says the start was requested, not that the
    # service survived. A unit that exits on boot — bad path, unreadable
    # .env, missing dependency — reports failure here, and the EXIT trap
    # rolls the whole install back.
    sleep 1
    for name in "$WORKER_NAME" "$SCHEDULER_NAME"; do
        if ! "${SC[@]}" is-active --quiet "$name" 2>/dev/null; then
            die "$name is not active after install. Investigate with: $sc_show status $name"
        fi
        say "running : $name"
    done

    if [ "$scope" = "user" ] && ! linger_enabled; then
        say "WARNING: lingering not enabled — both processes stop when this login ends."
        say "         enabling it needs an admin: sudo loginctl enable-linger $RUN_USER"
    fi
    say "remove with: $0 uninstall"
}

install_system() { install_systemd system; }
install_user()   { install_systemd user;   }

install_supervisor() {
    have_supervisor || die "supervisor not installed"
    have_passwordless || die "supervisor conf install needs root"

    local pair program command target tmp sup_status program_state attempt
    for pair in \
        "operation-erp-worker|$WORKER_COMMAND|$WORKER_SUPERVISOR_TARGET" \
        "operation-erp-scheduler|$SCHEDULER_COMMAND|$SCHEDULER_SUPERVISOR_TARGET"
    do
        IFS='|' read -r program command target <<< "$pair"
        PROGRAM_NAME="$program"
        COMMAND="$command"
        LOG_PATH="$WORKER_LOG"
        [ "$program" = "operation-erp-scheduler" ] && LOG_PATH="$SCHEDULER_LOG"

        # Supervisor reconciles itself through reread/update — a conf that
        # reappears is restarted, one that disappears is stopped — so there
        # is no prior-state array here, only a record of what we created.
        [ -e "$target" ] || RB_CREATED_UNITS+=("supervisor|$program")
        register_target supervisor "$target"

        tmp="$(mktemp)"
        render "$SUPERVISOR_CONF" > "$tmp"
        run_as_root cp "$tmp" "$target"
        rm -f "$tmp"
        say "installed: $target"
    done

    run_as_root supervisorctl reread >/dev/null
    run_as_root supervisorctl update >/dev/null

    # reread/update returning 0 does not mean either program came up. Poll
    # for RUNNING rather than checking once: startsecs=5 means a healthy
    # program still reads STARTING for its first five seconds, and a single
    # early check would reject a perfectly good install.
    for program in operation-erp-worker operation-erp-scheduler; do
        program_state=""
        for attempt in 1 2 3 4 5 6 7 8 9 10; do
            sup_status="$(run_as_root supervisorctl status 2>/dev/null || true)"
            program_state="$(printf '%s\n' "$sup_status" | awk -v p="$program" '$1==p {print $2}')"
            [ "$program_state" = "RUNNING" ] && break
            sleep 1
        done
        if [ "$program_state" != "RUNNING" ]; then
            die "$program is '${program_state:-not found}' after install, not RUNNING. Check supervisor's log."
        fi
        say "running : $program"
    done
    say "remove with: $0 uninstall"
}

# Cron fallback: one bounded line per process, flock-guarded so a slow run
# cannot overlap the next minute's. There is no restart policy to fall back
# on here — cron starts things and nothing else does — which is why both
# commands end by themselves and why the cron daemon itself is checked below.
install_cron() {
    have_cron || die "crontab not available"
    mkdir -p "$LOCK_DIR" "$(dirname "$WORKER_LOG")" "$(dirname "$SCHEDULER_LOG")"

    local current current_before
    current="$(crontab -l 2>/dev/null || true)"
    # Kept verbatim so a failed install can put the crontab back exactly as
    # it was, rather than leaving behind half of what this run wrote.
    current_before="$current"

    if ! have_flock; then
        say "WARNING: flock is missing — cron runs could overlap. Install util-linux."
    fi

    # Paths are quoted for /bin/sh, which is what cron hands each line to.
    # The order matters and is easy to get wrong: `cd` comes FIRST, then
    # flock, then the command. Written the other way round — flock ... cd
    # ... && php — flock would only be guarding a `cd` that happens in its
    # own subshell, the lock would never cover the real run, and the artisan
    # command would be left executing from cron's cwd with no artisan file.
    local wlock="" slock=""
    have_flock && wlock="flock -n \"$WORKER_LOCK\""
    have_flock && slock="flock -n \"$SCHEDULER_LOCK\""
    local cdprefix="cd \"$PROJECT_PATH\" &&"

    local added=0 added_worker=0 added_scheduler=0

    # Match any worker line, not just this script's marker: a hand-written
    # queue:work gets no second copy. Two workers would not duplicate jobs —
    # the queue's own locks prevent that — but they would compete, and the
    # extra one is resource spent on nothing.
    if cron_active_lines "$current" | grep -q "queue:work"; then
        say "queue worker cron line already present (not necessarily ours) — nothing to add"
    else
        current="$(printf '%s\n' "$current"
            printf '# %s — managed by deploy/queue-worker/install-worker.sh; remove with: install-worker.sh uninstall\n' "$WORKER_CRON_MARKER"
            printf '* * * * * %s %s "%s" %s >> "%s" 2>&1 # %s\n' \
                "$cdprefix" "$wlock" "$PHP_BIN" "$CRON_WORKER_COMMAND" "$WORKER_LOG" "$WORKER_CRON_MARKER")"
        added=1
        added_worker=1
    fi

    # Same for the scheduler, and the match is deliberately broader than the
    # marker: a hand-written `php artisan schedule:run` carries no marker,
    # and adding a second scheduler would start every task twice a minute.
    # Every task takes withoutOverlapping(), so nothing corrupts and no reminder
    # sends twice, but two schedulers is still one more than this machine should
    # run, and the extra one is pure waste.
    if cron_active_lines "$current" | grep -qE "schedule:(run|work)"; then
        say "scheduler cron line already present (not necessarily ours) — nothing to add"
        say "found: $(cron_active_lines "$current" | grep -E 'schedule:(run|work)' | head -1)"
    else
        current="$(printf '%s\n' "$current"
            printf '# %s — managed by deploy/queue-worker/install-worker.sh; remove with: install-worker.sh uninstall\n' "$SCHEDULER_CRON_MARKER"
            printf '* * * * * %s %s "%s" %s >> "%s" 2>&1 # %s\n' \
                "$cdprefix" "$slock" "$PHP_BIN" "$CRON_SCHEDULER_COMMAND" "$SCHEDULER_LOG" "$SCHEDULER_CRON_MARKER")"
        added=1
        added_scheduler=1
    fi

    if [ "$added" -eq 0 ]; then
        say "no cron changes needed"
        cron_daemon_check
        return
    fi

    # Restore point stays armed until everything below has passed, so a
    # rejected write is undone rather than left half-applied.
    RB_CRON_UNTOUCHED="$current_before"
    RB_CRON_TOUCHED=1
    printf '%s\n' "$current" | sed '/^$/{1d}' | crontab -

    # Confirm what is in the crontab now, not that the pipe exited 0.
    # Each line is checked only if this run was the one that added it — a
    # pre-existing foreign line is correct without carrying our marker.
    local written
    written="$(crontab -l 2>/dev/null || true)"
    if [ "$added_worker" = "1" ]; then
        printf '%s' "$written" | grep -q "$WORKER_CRON_MARKER" \
            || die "worker line is not in the crontab after writing it"
    fi
    if [ "$added_scheduler" = "1" ]; then
        printf '%s' "$written" | grep -q "$SCHEDULER_CRON_MARKER" \
            || die "scheduler line is not in the crontab after writing it"
    fi
    RB_CRON_TOUCHED=0

    local added_list=""
    [ "$added_worker" = "1" ] && added_list="worker"
    [ "$added_scheduler" = "1" ] && added_list="${added_list:+$added_list + }scheduler"
    say "installed cron line(s): ${added_list:-none} (marker(s): $WORKER_CRON_MARKER / $SCHEDULER_CRON_MARKER)"
    say "verify with: crontab -l"
    cron_daemon_check
    say "remove with: $0 uninstall"
}

# Lines in a crontab prove nothing if nothing reads them. This is the
# installed-but-dead case in its simplest form: a machine whose cron service
# is stopped has a perfect crontab and no scheduler at all.
cron_daemon_check() {
    local s found=""
    have_systemd || { say "could not check the cron daemon (no systemctl) — verify with: service cron status"; return; }
    for s in cron crond anacron; do
        if systemctl is-active --quiet "$s" 2>/dev/null; then
            say "cron daemon: active ($s) — the lines above will be run"
            found=1
            break
        fi
    done
    if [ -z "$found" ]; then
        say "WARNING: no active cron daemon detected — the lines above will never run."
        say "         Start one: sudo systemctl enable --now cron"
    fi
}

# A scheduler cron line left behind by hand is invisible to the marker check
# but perfectly live. In cron mode install_cron simply skips — no second
# scheduler. In every other mode we install a real second one, which would
# then run alongside it. Both runs take the same withoutOverlapping() mutex,
# so nothing corrupts and no reminder sends twice — but two schedulers are
# still one too many and the operator should decide which to keep.
warn_foreign_scheduler() {
    local mode="$1" sched_line
    have_cron || return 0
    sched_line="$(cron_active_lines "$(crontab -l 2>/dev/null || true)" | grep -E 'schedule:(run|work)' | head -1 || true)"
    [ -n "$sched_line" ] || return 0
    printf '%s' "$sched_line" | grep -q "$SCHEDULER_CRON_MARKER" && return 0

    say "WARNING: a cron scheduler line this script did not write is live:"
    say "         $sched_line"
    say "         It will keep running alongside the '$mode' scheduler just"
    say "         installed. Both take the same overlap lock, so nothing is"
    say "         duplicated — but leave only one:"
    say "           crontab -e   # delete the line above, or run: $0 uninstall"
}

# -------------------------------------------------------------- uninstall
# Each remover reports through $FOUND rather than its exit status, so
# `set -e` cannot abort the sweep halfway through. Critically, a unit that
# will not stop is LEFT IN PLACE: deleting the file under a running process
# removes the configuration systemd needs to manage it, and the next boot
# would resurrect something nobody can see or control.
FOUND=0
PRIV_SKIPPED=0
remove_system_unit() {
    local name="$1" target="$2"
    [ -f "$target" ] || return 0
    FOUND=1
    # Check before touching a root-owned path at all. Without this, an
    # uninstall run as a user with no sudo dies inside the first `sudo`
    # carrying nothing but the raw sudo error — and the rest of uninstall,
    # the user units and the crontab, neither of which needs root, never
    # runs either.
    if ! have_passwordless; then
        say "NOT REMOVED: $name needs root to stop and remove ($target)."
        say "             sudo is not available to this user. Finish as root:"
        say "               sudo $0 uninstall"
        PRIV_SKIPPED=1
        return 0
    fi
    run_as_root systemctl disable --now "$name" >/dev/null 2>&1 || true
    if run_as_root systemctl is-active --quiet "$name" 2>/dev/null; then
        say "NOT REMOVED: $name is still active, so $target was kept."
        say "             systemd still needs it to manage the running process."
        say "             Stop it, then re-run uninstall: sudo systemctl stop $name"
        return 0
    fi
    run_as_root rm -f "$target"
    run_as_root systemctl daemon-reload
    say "removed system unit: $name"
}

remove_user_unit() {
    local name="$1" target="$2"
    [ -f "$target" ] || return 0
    FOUND=1
    systemctl --user disable --now "$name" >/dev/null 2>&1 || true
    if systemctl --user is-active --quiet "$name" 2>/dev/null; then
        say "NOT REMOVED: $name is still active, so $target was kept."
        say "             Stop it first, then re-run uninstall: systemctl --user stop $name"
        return 0
    fi
    rm -f "$target" \
          "$USER_UNIT_DIR/multi-user.target.wants/$name" \
          "$USER_UNIT_DIR/default.target.wants/$name"
    systemctl --user daemon-reload 2>/dev/null || true
    say "removed user unit: $name"
}

uninstall() {
    local conf

    remove_system_unit "$WORKER_NAME" "$WORKER_SYSTEMD_TARGET"
    remove_system_unit "$SCHEDULER_NAME" "$SCHEDULER_SYSTEMD_TARGET"

    remove_user_unit "$WORKER_NAME" "$WORKER_USER_TARGET"
    remove_user_unit "$SCHEDULER_NAME" "$SCHEDULER_USER_TARGET"

    for conf in "$WORKER_SUPERVISOR_TARGET" "$SCHEDULER_SUPERVISOR_TARGET"; do
        [ -f "$conf" ] || continue
        FOUND=1
        if ! have_passwordless; then
            say "NOT REMOVED: $conf needs root to remove."
            say "             sudo is not available to this user. Finish as root:"
            say "               sudo $0 uninstall"
            PRIV_SKIPPED=1
            continue
        fi
        run_as_root rm -f "$conf"
        say "removed supervisor conf: $conf"
    done
    if have_supervisor; then
        run_as_root supervisorctl reread >/dev/null 2>&1 || true
        run_as_root supervisorctl update >/dev/null 2>&1 || true
    fi

    # Only this script's marked lines are removed. A hand-written
    # schedule:run line carries no marker and is deliberately left in place:
    # removing it would silently stop the scheduler this script is trying to replace.
    #
    # `|| true` on the filter is load-bearing: when the crontab holds
    # nothing BUT our lines, grep -v has nothing to keep and exits 1, which
    # under `pipefail` would abort uninstall here — after the lines were
    # already gone — reporting failure for a successful removal.
    if have_cron && crontab -l 2>/dev/null | grep -qE "$WORKER_CRON_MARKER|$SCHEDULER_CRON_MARKER"; then
        local kept
        kept="$(crontab -l 2>/dev/null | grep -vE "$WORKER_CRON_MARKER|$SCHEDULER_CRON_MARKER" || true)"
        if [ -n "$kept" ]; then
            printf '%s\n' "$kept" | crontab -
        else
            printf '' | crontab -
        fi
        say "removed crontab lines"
        FOUND=1
    fi

    if [ "$PRIV_SKIPPED" = "1" ]; then
        say "PARTIAL: anything marked NOT REMOVED above is still installed."
        say "         Finish as root: sudo $0 uninstall"
    elif [ "$FOUND" -eq 0 ]; then
        say "nothing installed by this script"
    else
        say "done. (lock files and logs under storage/ were left in place.)"
    fi
    cron_daemon_check
    # Non-zero only when something was left behind: a partial removal that
    # reported success would be the same mistake as the silent one.
    [ "$PRIV_SKIPPED" = "0" ] || exit 1
}

# ----------------------------------------------------------------- status
# Read-only by design: status is the command people run when they suspect
# something, and it must not be able to change the machine while reporting.
status() {
    local name target worker_line sched_line i

    printf 'project : %s\n' "$PROJECT_PATH"
    printf 'php     : %s\n' "$PHP_BIN"
    printf 'owner   : %s\n' "$RUN_USER"
    printf 'mode    : auto would pick: %s\n\n' "$(detect_mode readonly)"

    for name in "$WORKER_NAME" "$SCHEDULER_NAME"; do
        target="$SYSTEMD_TARGET_DIR/$name"
        if [ -f "$target" ]; then
            printf 'system unit   %-30s: %s\n' "$name" "$(systemctl is-active "$name" 2>/dev/null || true)"
        fi
    done
    for name in "$WORKER_NAME" "$SCHEDULER_NAME"; do
        target="$USER_UNIT_DIR/$name"
        if [ -f "$target" ]; then
            printf 'user unit     %-30s: %s (linger=%s)\n' "$name" \
                "$(systemctl --user is-active "$name" 2>/dev/null || true)" \
                "$(loginctl show-user "$RUN_USER" -p Linger --value 2>/dev/null || echo '?')"
        fi
    done

    if have_supervisor; then
        supervisorctl status operation-erp-worker operation-erp-scheduler 2>/dev/null || printf 'supervisor    : not installed\n'
    fi

    if have_cron; then
        worker_line="$(cron_active_lines "$(crontab -l 2>/dev/null || true)" | grep 'queue:work' | head -1 || true)"
        sched_line="$(cron_active_lines "$(crontab -l 2>/dev/null || true)" | grep -E 'schedule:(run|work)' | head -1 || true)"
        if [ -n "$worker_line" ]; then
            printf 'cron worker   : present%s\n' \
                "$(printf '%s' "$worker_line" | grep -q "$WORKER_CRON_MARKER" && printf ' (ours)' || printf ' (foreign)')"
        else
            printf 'cron worker   : absent\n'
        fi
        if [ -n "$sched_line" ]; then
            printf 'cron scheduler: present%s, %s\n' \
                "$(printf '%s' "$sched_line" | grep -q "$SCHEDULER_CRON_MARKER" && printf ' (ours)' || printf ' (foreign)')" \
                "$(printf '%s' "$sched_line" | grep -q 'schedule:run' && printf 'one-shot per tick' || printf 'long-running')"
        else
            printf 'cron scheduler: absent\n'
        fi
        # Lines in a crontab prove nothing if no daemon reads them — this is
        # the simplest form of installed-but-dead.
        cron_daemon_check
    fi

    # pgrep uses extended regular expressions, where | and () are already
    # operators — writing them as \(...\|...\) would match a LITERAL
    # parenthesised string, which matches no real scheduler process at all.
    # -vF "$0" keeps status from reporting its own invocation (or a shell
    # running this script) as a live scheduler.
    printf 'live worker   : %s\n' \
        "$(pgrep -af 'artisan queue:work' | grep -vF "$0" | grep -v pgrep || echo 'none')"
    printf 'live scheduler: %s\n' \
        "$(pgrep -af 'artisan schedule:(work|run)' | grep -vF "$0" | grep -v pgrep || echo 'none')"

    printf '\nA line above reading "absent" for a process this script did not\n'
    printf 'install is not an error — the operator may supervise it another way.\n'
    printf 'Installed-but-dead is the case to worry about: "is-active", the\n'
    printf 'live-process lines and the cron daemon line below can show that.\n'
    printf 'A scheduler showing "present" but "live scheduler: none" is normal\n'
    printf 'for schedule:run — it runs for well under a second each minute, so\n'
    printf 'most snapshots miss it.\n'
}

# ------------------------------------------------------------------- main
case "$CMD" in
    install)
        MODE="$(detect_mode live)"
        printf 'Installing queue worker + scheduler supervision (mode: %s)\n' "$MODE"
        RB_ACTIVE=1
        "install_${MODE%% *}"
        RB_ACTIVE=0
        if [ -n "$RB_STASH" ]; then
            rm -rf "$RB_STASH"
            RB_STASH=""
        fi
        [ "$MODE" = "cron" ] || warn_foreign_scheduler "$MODE"
        printf '\nInstalled is not the same as running — verify with: %s status\n' "$0"
        ;;
    uninstall) uninstall ;;
    status)    status ;;
esac
