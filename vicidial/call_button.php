<?php
// call_button.php - Simple WebRTC Call Button
?>
<!DOCTYPE html>
<html>
<head>
    <title>Call 09639995999</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            padding: 40px;
            text-align: center;
            max-width: 400px;
            width: 100%;
        }
        h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 24px;
        }
        .number {
            color: #667eea;
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 30px;
        }
        #callButton {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            border: none;
            padding: 20px 40px;
            font-size: 18px;
            border-radius: 50px;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin: 0 auto;
        }
        #callButton:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.4);
        }
        #callButton:disabled {
            background: #6c757d;
            transform: none;
            box-shadow: none;
            cursor: not-allowed;
        }
        #callButton.calling {
            background: linear-gradient(135deg, #ffc107, #fd7e14);
        }
        #callButton.connected {
            background: linear-gradient(135deg, #dc3545, #e83e8c);
        }
        #status {
            padding: 15px;
            margin: 20px 0;
            border-radius: 10px;
            font-weight: 500;
            min-height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .status-ready { 
            background: #d4edda; 
            color: #155724; 
            border: 1px solid #c3e6cb;
        }
        .status-connecting { 
            background: #fff3cd; 
            color: #856404; 
            border: 1px solid #ffeaa7;
        }
        .status-connected { 
            background: #cce5ff; 
            color: #004085; 
            border: 1px solid #b8daff;
        }
        .status-error { 
            background: #f8d7da; 
            color: #721c24; 
            border: 1px solid #f5c6cb;
        }
        .hangup-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 25px;
            cursor: pointer;
            margin-top: 15px;
            display: none;
        }
        .hangup-btn:hover {
            background: #c82333;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Click to Call</h1>
        <div class="number">09639995999</div>
        
        <button id="callButton" onclick="makeCall()">
            <span>??</span>
            <span id="buttonText">Call Now</span>
        </button>
        
        <div id="status" class="status-ready">
            Ready to make a call
        </div>
        
        <button id="hangupButton" class="hangup-btn" onclick="hangupCall()">
            ?? Hang Up
        </button>
        
        <audio id="remoteAudio" autoplay></audio>
    </div>

    <script>
        let pc = null;
        let ws = null;
        let isCalling = false;

        const callButton = document.getElementById('callButton');
        const hangupButton = document.getElementById('hangupButton');
        const buttonText = document.getElementById('buttonText');
        const statusDiv = document.getElementById('status');
        const remoteAudio = document.getElementById('remoteAudio');

        function updateStatus(message, statusClass) {
            statusDiv.textContent = message;
            statusDiv.className = `status-${statusClass}`;
        }

        function updateButtonState(state) {
            callButton.disabled = (state !== 'ready');
            callButton.className = state;
            buttonText.textContent = 
                state === 'ready' ? 'Call Now' :
                state === 'calling' ? 'Calling...' :
                state === 'connected' ? 'Connected' : 'Call Now';
            
            hangupButton.style.display = (state === 'connected' || state === 'calling') ? 'block' : 'none';
        }

        async function makeCall() {
            if (isCalling) return;
            
            isCalling = true;
            updateButtonState('calling');
            updateStatus('Connecting to server...', 'connecting');

            try {
                // Get microphone access first
                const stream = await navigator.mediaDevices.getUserMedia({ 
                    audio: true, 
                    video: false 
                });

                updateStatus('Microphone access granted, setting up call...', 'connecting');

                // Create WebSocket connection
                ws = new WebSocket('wss://voiceblasting.wetechhub.com:8089/ws');

                ws.onopen = function() {
                    updateStatus('WebSocket connected, authenticating...', 'connecting');
                    
                    // Create peer connection
                    pc = new RTCPeerConnection({
                        iceServers: [
                            { urls: 'stun:stun.l.google.com:19302' },
                            { urls: 'stun:stun1.l.google.com:19302' }
                        ]
                    });

                    // Add local audio stream
                    stream.getTracks().forEach(track => {
                        pc.addTrack(track, stream);
                    });

                    // Handle incoming audio
                    pc.ontrack = function(event) {
                        console.log('Received remote audio stream');
                        remoteAudio.srcObject = event.streams[0];
                        updateStatus('Call connected! You can speak now.', 'connected');
                        updateButtonState('connected');
                    };

                    // Handle connection state changes
                    pc.oniceconnectionstatechange = function() {
                        console.log('ICE connection state:', pc.iceConnectionState);
                        
                        if (pc.iceConnectionState === 'connected') {
                            updateStatus('Call established successfully!', 'connected');
                        } else if (pc.iceConnectionState === 'disconnected' || 
                                  pc.iceConnectionState === 'failed') {
                            updateStatus('Call disconnected', 'error');
                            resetCall();
                        }
                    };

                    // Create and send offer
                    pc.createOffer()
                        .then(offer => pc.setLocalDescription(offer))
                        .then(() => {
                            // Send call request to Asterisk
                            const message = {
                                action: 'call',
                                sip_user: '5555',
                                sip_password: 'W3T3chHub123', 
                                destination: '09639995999',
                                sdp: pc.localDescription
                            };
                            ws.send(JSON.stringify(message));
                            updateStatus('Calling 09639995999...', 'connecting');
                        });

                    // Handle WebSocket messages
                    ws.onmessage = function(event) {
                        try {
                            const data = JSON.parse(event.data);
                            console.log('WebSocket message:', data);

                            if (data.sdp) {
                                // Set remote SDP answer
                                pc.setRemoteDescription(new RTCSessionDescription(data.sdp))
                                    .then(() => {
                                        console.log('Remote description set successfully');
                                    });
                            } else if (data.error) {
                                updateStatus('Error: ' + data.error, 'error');
                                resetCall();
                            }
                        } catch (e) {
                            console.error('Error parsing WebSocket message:', e);
                        }
                    };
                };

                ws.onerror = function(error) {
                    console.error('WebSocket error:', error);
                    updateStatus('Connection failed. Please try again.', 'error');
                    resetCall();
                };

                ws.onclose = function() {
                    console.log('WebSocket connection closed');
                    if (isCalling) {
                        updateStatus('Connection lost', 'error');
                        resetCall();
                    }
                };

            } catch (error) {
                console.error('Error starting call:', error);
                
                if (error.name === 'NotAllowedError') {
                    updateStatus('Microphone access denied. Please allow microphone access.', 'error');
                } else {
                    updateStatus('Error: ' + error.message, 'error');
                }
                
                resetCall();
            }
        }

        function hangupCall() {
            if (ws && ws.readyState === WebSocket.OPEN) {
                ws.send(JSON.stringify({ action: 'hangup' }));
            }
            resetCall();
            updateStatus('Call ended', 'ready');
        }

        function resetCall() {
            isCalling = false;
            updateButtonState('ready');
            
            // Close peer connection
            if (pc) {
                pc.close();
                pc = null;
            }
            
            // Close WebSocket
            if (ws) {
                ws.close();
                ws = null;
            }
            
            // Stop audio tracks
            if (remoteAudio.srcObject) {
                remoteAudio.srcObject.getTracks().forEach(track => track.stop());
                remoteAudio.srcObject = null;
            }
        }

        // Handle page unload
        window.addEventListener('beforeunload', function() {
            if (isCalling) {
                hangupCall();
            }
        });
    </script>
</body>
</html>