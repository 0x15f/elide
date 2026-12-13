# Installed defaults

This gate uses a fresh copy of the official installed integration application, including its synthetic `App\ElideProbe` fixture. Run through the [scenario runner](../run.py). The installed CLI creates `elide.php` with `init`. No flags change the two default passes, empty class selection or empty intrinsics. The compiler scans the application normally.

Each of four fresh PHP processes runs the same behavior probe.

- Native Laravel establishes the expected values and callback order before compilation.
- Production activates the verified build before framework declarations load.
- Preloaded mode loads Laravel’s facade and container first. Their native declarations must retain ownership after activation.
- Diagnostic mode runs a separately verified copy with branch markers in two framework overlays. The production tree stays byte-identical. Invoke this gate only in a disposable application.

The probe shadows the container namespace’s `array_pop` function. Native construction must preserve three root build-stack pops, including a parameter override and recovery. Default construction deliberately retains the SDK path. Eligible container callbacks can still skip dispatch, and a newly registered matching callback must run. The facade test covers a cold lookup, cached call, root swap, dynamic method and rebinding.

The offline verifier checks the ordered diagnostic trace, hashes, profile and exact outcomes. Rechecking actual installed files and marker selection requires running the fixture again. Trace hits come only from the diagnostic copy. Neither successful ownership checks nor branch counts establish a performance gain.
