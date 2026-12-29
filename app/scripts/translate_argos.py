import sys
from functools import partial

import minisbd

# Argos 1.11 imports SBDetect at startup. Its ONNX pool has a separate limit.
minisbd.SBDetect = partial(minisbd.SBDetect, max_threads=1)

from argostranslate.translate import translate

print(translate(sys.stdin.read(), "en", "es"))
