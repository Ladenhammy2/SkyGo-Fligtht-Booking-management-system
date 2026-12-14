' Spawn a process with no console window and no console handle —
' the child survives its launcher and can never receive a
' CTRL_CLOSE shutdown (the thing that kept killing Apache).
' Usage: wscript //nologo run-hidden.vbs "<exe>" "<arg1>" "<arg2>" ...
Set sh  = CreateObject("WScript.Shell")
Set arg = WScript.Arguments
cmd = arg(0)
For i = 1 To arg.Count - 1
    cmd = cmd & " " & arg(i)
Next
sh.Run cmd, 0, False
