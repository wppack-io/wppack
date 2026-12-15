# AWS Emulator (https://github.com/aws/aws-emulator) for the tests; started by
# bin/test-services. AWS publishes no image, so this installs its RPM, pinned by
# version and SHA-256. Newer versions are listed in
# https://downloads.aws.com/aws-emulator/packages/aws-emulator/LTS/versions.json
FROM public.ecr.aws/amazonlinux/amazonlinux:2023-minimal
ARG TARGETARCH
ARG VERSION=1.0.1237
ARG SHA256_X86_64=040ca69ab246a3fb599263fc9556e6430f0a0db251b979d6cb812ea7a299155c
ARG SHA256_AARCH64=0d4bdb3ae9c6e75ebdc94ace98dd44c2576da159f18d0c5a05d6be8ccdeb2a10
RUN case "$TARGETARCH" in \
      amd64) arch=x86_64 sha256=$SHA256_X86_64 ;; \
      arm64) arch=aarch64 sha256=$SHA256_AARCH64 ;; \
      *) echo "no AWS Emulator package for $TARGETARCH" >&2; exit 1 ;; \
    esac \
  && curl -fsSLo /tmp/aws-emulator.rpm \
    "https://downloads.aws.com/aws-emulator/packages/aws-emulator/LTS/aws-emulator-${VERSION}-1-${arch}.rpm" \
  && echo "$sha256  /tmp/aws-emulator.rpm" | sha256sum -c - \
  && rpm -i /tmp/aws-emulator.rpm && rm /tmp/aws-emulator.rpm \
  && mkdir -p /home/emulator/.aws/emulator && chown -R 1000 /home/emulator
USER 1000
ENV HOME=/home/emulator EMULATOR_TELEMETRY=off
EXPOSE 9297
ENTRYPOINT ["aws-emulator", "--bind", "0.0.0.0", "--telemetry", "off"]
