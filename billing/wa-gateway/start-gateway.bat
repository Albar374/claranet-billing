@echo off
cd /d C:\xampp\htdocs\billing\wa-gateway
C:\Users\LENOVO\AppData\Roaming\npm\pm2.cmd resurrect
timeout /t 3
C:\Users\LENOVO\AppData\Roaming\npm\pm2.cmd start server.js --name wa-gateway --restart-delay 5000 --max-restarts 10 2>/dev/null
C:\Users\LENOVO\AppData\Roaming\npm\pm2.cmd save
