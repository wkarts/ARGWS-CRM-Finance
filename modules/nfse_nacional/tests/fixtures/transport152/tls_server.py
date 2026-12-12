"""Loopback-only mTLS test server. Synthetic certificates and fiscal response."""
import json, socket, ssl, struct, sys, time
from pathlib import Path
root=Path(sys.argv[1]); mode=sys.argv[2]
context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
context.load_cert_chain(root/'server.pem',root/'server.key')
context.load_verify_locations(cafile=str(root/'client.pem'))
context.verify_mode=ssl.CERT_REQUIRED
context.set_alpn_protocols(['http/1.1'])
body=(root/'response.json').read_bytes(); observations=[]
with socket.socket() as listener:
    listener.bind(('127.0.0.1',0)); listener.listen(4); listener.settimeout(10)
    print(listener.getsockname()[1],flush=True)
    for attempt in range(1 if mode=='throttle' else 2):
        raw,_=listener.accept(); raw.settimeout(5)
        with context.wrap_socket(raw,server_side=True) as conn:
            request=b''
            while b'\r\n\r\n' not in request and len(request)<16384:
                chunk=conn.recv(4096)
                if not chunk:break
                request+=chunk
            observations.append({'request':request.split(b'\r\n')[0].decode(),'client_certificate':bool(conn.getpeercert()),'tls':conn.version()})
            if attempt==0:
                if mode=='partial':conn.sendall(b'HTTP/1.1 200 OK\r\nContent-Length: 99999\r\nConnection: close\r\n\r\n{"LoteDFe":')
                elif mode=='throttle':conn.sendall(b'HTTP/1.1 429 Too Many Requests\r\nRetry-After: 120\r\nContent-Length: 99999\r\nConnection: close\r\n\r\npartial')
                if mode != 'reset': time.sleep(0.1)  # Deliver headers before interrupting the body.
                conn.setsockopt(socket.SOL_SOCKET,socket.SO_LINGER,struct.pack('ii',1,0))
            else:
                conn.sendall(b'HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: '+str(len(body)).encode()+b'\r\nConnection: close\r\n\r\n'+body)
(root/'observations.json').write_text(json.dumps(observations))
