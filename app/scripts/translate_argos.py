import sys
import time
from functools import partial

started = time.monotonic()

import minisbd

# Argos 1.11 imports SBDetect at startup. Its ONNX pool has a separate limit.
minisbd.SBDetect = partial(minisbd.SBDetect, max_threads=1)

from argostranslate.translate import translate

if "--require-int8" in sys.argv[1:]:
    from argostranslate import settings
    import ctranslate2

    if getattr(settings, "compute_type", None) != "int8":
        sys.exit("Esta versión de Argos no está aplicando ARGOS_COMPUTE_TYPE=int8.")
    if "int8" not in ctranslate2.get_supported_compute_types("cpu"):
        sys.exit("CTranslate2 no admite int8 en esta CPU.")

print(translate(sys.stdin.read(), "en", "es"))

if "--benchmark" in sys.argv[1:]:
    import resource

    usage = resource.getrusage(resource.RUSAGE_SELF)
    rss_kib = usage.ru_maxrss / 1024 if sys.platform == "darwin" else usage.ru_maxrss
    print(
        f"ARGOS_BENCH {time.monotonic() - started:.3f} "
        f"{usage.ru_utime:.3f} {usage.ru_stime:.3f} {int(rss_kib)}",
        file=sys.stderr,
    )
