# dsqlproxy from pistachio (MIT, https://github.com/winebarrel/pistachio): a
# proxy in front of PostgreSQL that accepts and rejects SQL the way Aurora DSQL
# does. Started by bin/test-services. It has no release of its own, so it is
# built from a pinned pistachio release.
FROM golang:1.27-alpine AS build
ARG PISTACHIO_VERSION=v1.93.0
ARG PISTACHIO_COMMIT=ef7ce9d41b7837788e346c4059644b3d2e3fd427
RUN apk add --no-cache git build-base \
  && git clone --quiet --branch "$PISTACHIO_VERSION" --depth 1 https://github.com/winebarrel/pistachio.git /src \
  && test "$(git -C /src rev-parse HEAD)" = "$PISTACHIO_COMMIT"
WORKDIR /src
RUN CGO_ENABLED=1 go build -o /dsqlproxy ./test/dsql/proxy

FROM alpine:3.24
COPY --from=build /dsqlproxy /usr/local/bin/dsqlproxy
USER nobody
EXPOSE 5432
ENTRYPOINT ["dsqlproxy", "-l", "0.0.0.0:5432"]
