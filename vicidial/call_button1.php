<?php
// call_button_jssip.php - JsSIP ??????? ???
?>
<!DOCTYPE html>
<html>
<head>
    <title>Call 09639995999</title>
    <script src="https://cdn.jsdelivr.net/npm/jssip@3.10.0/lib/jssip.min.js"></script>
    <style>
        /* ???? style ???? ??? ????? */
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
        .status-ready { background: #d4edda; color: #155724; }
        .status-connecting { background: #fff3cd; color: #856404; }
        .status-connected { background: #cce5ff; color: #004085; }
        .status-error { background: #f8d7da; color: #721c24; }
        .hangup-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 25px;
            cursor: pointer;
            margin-top: 15px;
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
        
        <button id="hangupButton" class="hangup-btn" onclick="hangupCall()" style="display: none;">
            ?? Hang Up
        </button>
        
        <audio id="remoteAudio" autoplay></audio>
    </div>

    <script>
        let sipSession = null;
        let ua = null;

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
            callButton.disabled = (state === 'calling' || state === 'connected');
            buttonText.textContent = 
                state === 'ready' ? 'Call Now' :
                state === 'calling' ? 'Calling...' :
                'Connected';
            
            hangupButton.style.display = (state === 'connected' || state === 'calling') ? 'block' : 'none';
        }

        async function makeCall() {
            try {
                updateButtonState('calling');
                updateStatus('Initializing SIP connection...', 'connecting');

                // JsSIP configuration
                const configuration = {
                    sockets: [new JsSIP.WebSocketInterface('wss://voiceblasting.wetechhub.com:8089/ws')],
                    uri: 'sip:5555@voiceblasting.wetechhub.com',
                    password: 'W3T3chHub123',
                    realm: 'voiceblasting.wetechhub.com',
                    display_name: 'Web Caller'
                };

                // Create User Agent
                ua = new JsSIP.UA(configuration);

                ua.on('connected', () => {
                    updateStatus('Connected to server, making call...', 'connecting');
                    makeCallRequest();
                });

                ua.on('disconnected', () => {
                    updateStatus('Disconnected from server', 'error');
                    resetCall();
                });

                ua.on('registrationFailed', (response) => {
                    updateStatus('Registration failed: ' + response.cause, 'error');
                    resetCall();
                });

                ua.on('newRTCSession', (data) => {
                    const session = data.session;
                    
                    session.on('accepted', () => {
                        updateStatus('Call connected! You can speak now.', 'connected');
                        updateButtonState('connected');
                    });

                    session.on('ended', () => {
                        updateStatus('Call ended', 'ready');
                        resetCall();
                    });

                    session.on('failed', (cause) => {
                        updateStatus('Call failed: ' + cause, 'error');
                        resetCall();
                    });
                });

                // Start connection
                ua.start();

            } catch (error) {
                console.error('Error:', error);
                updateStatus('Error: ' + error.message, 'error');
                resetCall();
            }
        }

        function makeCallRequest() {
            try {
                const eventHandlers = {
                    'progress': function(e) {
                        updateStatus('Call in progress...', 'connecting');
                    },
                    'failed': function(e) {
                        updateStatus('Call failed', 'error');
                        resetCall();
                    },
                    'ended': function(e) {
                        updateStatus('Call ended', 'ready');
                        resetCall();
                    },
                    'confirmed': function(e) {
                        updateStatus('Call confirmed!', 'connected');
                    }
                };

                const options = {
                    'eventHandlers': eventHandlers,
                    'mediaConstraints': { 'audio': true, 'video': false },
                    'pcConfig': {
                        'iceServers': [
                            { urls: 'stun:stun.l.google.com:19302' }
                        ]
                    }
                };

                sipSession = ua.call('09639995999', options);
                
                updateStatus('Calling 09639995999...', 'connecting');

            } catch (error) {
                console.error('Call error:', error);
                updateStatus('Call setup failed', 'error');
                resetCall();
            }
        }

        function hangupCall() {
            if (sipSession) {
                sipSession.terminate();
            }
            resetCall();
            updateStatus('Call ended', 'ready');
        }

        function resetCall() {
            updateButtonState('ready');
            
            if (ua) {
                ua.stop();
                ua = null;
            }
            
            sipSession = null;
        }

        // Page unload handling
        window.addEventListener('beforeunload', function() {
            if (sipSession) {
                hangupCall();
            }
        });
    </script>
</body>
</html>