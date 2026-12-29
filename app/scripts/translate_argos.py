import sys
from functools import partial

import minisbd

# Argos 1.11 imports SBDetect at startup. Its ONNX pool has a separate limit.
minisbd.SBDetect = partial(minisbd.SBDetect, max_threads=1)

from argostranslate.translate import translate

if sys.argv[1:] == ["--require-int8"]:
    from argostranslate import settings
    import ctranslate2

    if getattr(settings, "compute_type", None) != "int8":
        sys.exit("Esta versión de Argos no está aplicando ARGOS_COMPUTE_TYPE=int8.")
    if "int8" not in ctranslate2.get_supported_compute_types("cpu"):
        sys.exit("CTranslate2 no admite int8 en esta CPU.")

print(translate(sys.stdin.read(), "en", "es"))
