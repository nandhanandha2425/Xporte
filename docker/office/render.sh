#!/bin/sh
set -eu
umask 007

# Jobs are published as a directory with a ready marker. The renderer has only the spool and a private tmpfs.
while true; do
    for ready in /spool/*/ready; do
        [ -f "$ready" ] || continue
        job=${ready%/ready}
        id=${job##*/}
        case "$id" in ''|*[!0123456789abcdef]*) continue ;; esac
        [ "${#id}" -eq 32 ] || continue
        mv "$ready" "$job/working" 2>/dev/null || continue

        work=$(mktemp -d /tmp/marketplace-office.XXXXXXXX)
        rendered=false
        for extension in docx xlsx; do
            if [ -f "$job/document.$extension" ] && [ ! -L "$job/document.$extension" ]; then
                if cp "$job/document.$extension" "$work/document.$extension" &&
                    (ulimit -f 20480
                     timeout -k 3s 35s soffice "-env:UserInstallation=file://$work/profile" \
                        --headless --nologo --nodefault --norestore --convert-to pdf \
                        --outdir "$work" "$work/document.$extension" </dev/null >/dev/null 2>&1) &&
                    [ -s "$work/document.pdf" ] &&
                    cp "$work/document.pdf" "$job/output.tmp" &&
                    mv "$job/output.tmp" "$job/output.pdf"; then
                    rendered=true
                fi
                break
            fi
        done
        rm -rf -- "$work"
        if [ "$rendered" = false ] && [ -d "$job" ]; then
            touch "$job/failed" 2>/dev/null || true
        fi
    done
    sleep 1
done
