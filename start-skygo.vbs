' SkyGo stack launcher — runs skygo-up.bat with no console window.
' Copy of this file lives in the user Startup folder so the stack
' comes up automatically at logon.
Set sh = CreateObject("WScript.Shell")
sh.Run """C:\xampp\htdocs\flight\skygo-up.bat""", 0, False
