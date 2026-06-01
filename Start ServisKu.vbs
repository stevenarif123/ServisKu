' ============================================================================
' ServisKu - Quick Launcher (PHP Server + WA Gateway)
' Double-click file ini untuk menjalankan ServisKu + WA Gateway
' ============================================================================

Dim WshShell, FSO, appDir, batFile, waGatewayDir, nodeExe, pidFile

Set WshShell = CreateObject("WScript.Shell")
Set FSO = CreateObject("Scripting.FileSystemObject")

' Dapatkan direktori script ini
appDir = FSO.GetParentFolderName(WScript.ScriptFullName)
batFile = appDir & "\ServisKu.bat"
waGatewayDir = appDir & "\wa-gateway"
pidFile = waGatewayDir & "\.run\gateway.pid"

' ── 1. Jalankan WA Gateway (Node.js) jika belum berjalan ──────────────────
Dim gatewayRunning
gatewayRunning = False

' Cek apakah PID file ada dan proses masih hidup
If FSO.FileExists(pidFile) Then
    Dim pidContent, pid
    Set pidFileObj = FSO.OpenTextFile(pidFile, 1)
    pidContent = Trim(pidFileObj.ReadAll())
    pidFileObj.Close
    
    If pidContent <> "" Then
        ' Cek apakah proses dengan PID tersebut masih berjalan
        Dim execResult
        Set execResult = WshShell.Exec("cmd /c tasklist /FI ""PID eq " & pidContent & """ /NH 2>NUL")
        Dim output
        output = execResult.StdOut.ReadAll()
        If InStr(output, pidContent) > 0 And InStr(output, "node") > 0 Then
            gatewayRunning = True
        End If
    End If
End If

' Start WA Gateway jika belum berjalan
If Not gatewayRunning Then
    ' Cek apakah node_modules sudah ada (npm install sudah dijalankan)
    If FSO.FolderExists(waGatewayDir & "\node_modules") Then
        ' Cek apakah .env sudah ada
        If FSO.FileExists(waGatewayDir & "\.env") Then
            ' Buat folder .run jika belum ada
            If Not FSO.FolderExists(waGatewayDir & "\.run") Then
                FSO.CreateFolder(waGatewayDir & "\.run")
            End If
            
            ' Jalankan WA Gateway di background (hidden window)
            WshShell.Run "cmd /c cd /d """ & waGatewayDir & """ && node src/index.js", 0, False
            WScript.Sleep 2000 ' Tunggu 2 detik agar gateway siap
        Else
            ' .env belum ada - tampilkan peringatan tapi tetap lanjut
            MsgBox "WA Gateway: File .env belum dikonfigurasi." & vbCrLf & vbCrLf & _
                   "Salin wa-gateway\.env.example ke wa-gateway\.env" & vbCrLf & _
                   "dan isi WA_AUTH_TOKEN." & vbCrLf & vbCrLf & _
                   "ServisKu tetap akan berjalan tanpa WA Gateway.", _
                   vbExclamation, "ServisKu - WA Gateway"
        End If
    Else
        ' node_modules belum ada - tampilkan peringatan tapi tetap lanjut
        MsgBox "WA Gateway: Dependencies belum di-install." & vbCrLf & vbCrLf & _
               "Jalankan perintah berikut di terminal:" & vbCrLf & _
               "  cd wa-gateway" & vbCrLf & _
               "  npm install" & vbCrLf & vbCrLf & _
               "ServisKu tetap akan berjalan tanpa WA Gateway.", _
               vbExclamation, "ServisKu - WA Gateway"
    End If
End If

' ── 2. Jalankan ServisKu PHP Server ───────────────────────────────────────
WshShell.Run """" & batFile & """", 1, False

Set FSO = Nothing
Set WshShell = Nothing
