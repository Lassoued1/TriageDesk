# Local rehearsal tools; never used as an application image.
FROM docker:cli
RUN apk add --no-cache bash age rclone curl coreutils findutils
WORKDIR /work
