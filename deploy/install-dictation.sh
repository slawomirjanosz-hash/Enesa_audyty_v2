#!/usr/bin/env bash
set -Eeuo pipefail
# Public, pinned source and multilingual model. No user audio leaves the application.
destination="$(pwd)/.runtime/dictation"
mkdir -p "$destination"
build_dir=$(mktemp -d)
trap 'rm -rf -- "$build_dir"' EXIT
git clone --quiet --depth 1 --branch v1.9.6 https://github.com/ggml-org/whisper.cpp.git "$build_dir/source"
[[ "$(git -C "$build_dir/source" rev-parse HEAD)" == "96ec4d9823e9d0211944172da35f9f29134af990" ]]
cmake -S "$build_dir/source" -B "$build_dir/build" -DCMAKE_BUILD_TYPE=Release -DGGML_NATIVE=OFF -DBUILD_SHARED_LIBS=OFF -DWHISPER_BUILD_TESTS=OFF
cmake --build "$build_dir/build" --target whisper-cli -j2
install -m 755 "$build_dir/build/bin/whisper-cli" "$destination/whisper-cli"
install -m 644 "$build_dir/source/LICENSE" "$destination/WHISPER-CPP-LICENSE"
curl --fail --location --retry 3 "https://raw.githubusercontent.com/openai/whisper/v20240930/LICENSE" -o "$destination/MODEL-LICENSE"
curl --fail --location --retry 3 "https://huggingface.co/ggerganov/whisper.cpp/resolve/5359861c739e955e79d9a303bcbc70fb988958b1/ggml-base.bin" -o "$destination/ggml-base.bin"
printf '%s  %s\n' '60ed5bc3dd14eea856493d334349b405782ddcaf0028d4b5df4088345fba2efe' "$destination/ggml-base.bin" | sha256sum --check
