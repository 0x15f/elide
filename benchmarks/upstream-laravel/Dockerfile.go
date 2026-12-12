FROM golang:1.27.4 AS build
WORKDIR /src
COPY . .
RUN CGO_ENABLED=0 go build -p=2 -mod=readonly -trimpath -ldflags="-s -w" -o /out/app .
# Retain Debian CA certificates and timezone files; no host credentials enter this image.
FROM debian:bookworm-slim
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates && rm -rf /var/lib/apt/lists/*
COPY --from=build /out/app /app
WORKDIR /work
ENTRYPOINT ["/app"]
