"""Exercise the publisher with real OpenSSL and simulated Nginx/systemctl."""
import importlib.machinery
import importlib.util
from pathlib import Path
import subprocess
import tempfile

source = Path(__file__).resolve().parents[1] / "resources/cloudpanel-tls-publisher.txt"
loader = importlib.machinery.SourceFileLoader("publisher", str(source))
spec = importlib.util.spec_from_loader(loader.name, loader)
publisher = importlib.util.module_from_spec(spec)
loader.exec_module(publisher)

DOMAIN = "crm.example.com"


def openssl(*args):
    subprocess.run(["openssl", *map(str, args)], check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)


def assert_error(expected, callback):
    try:
        callback()
    except publisher.PublisherError as exc:
        assert str(exc) == expected, str(exc)
    else:
        raise AssertionError(f"Expected {expected}")


with tempfile.TemporaryDirectory() as work:
    root = Path(work)
    publisher.CERTS = root / "deployed"
    publisher.CA_FILE = str(root / "root.pem")
    destination = publisher.CERTS / DOMAIN
    destination.mkdir(parents=True)
    openssl("req","-x509","-newkey","rsa:2048","-nodes","-keyout",root/"root.key","-out",root/"root.pem",
            "-subj","/CN=Multiempresa test CA","-days","10")
    openssl("req","-new","-newkey","rsa:2048","-nodes","-keyout",root/"int.key","-out",root/"int.csr",
            "-subj","/CN=Multiempresa test intermediate")
    (root / "int.cnf").write_text("basicConstraints=critical,CA:TRUE,pathlen:0\nkeyUsage=critical,keyCertSign,cRLSign\n")
    openssl("x509","-req","-in",root/"int.csr","-CA",root/"root.pem","-CAkey",root/"root.key","-CAcreateserial",
            "-out",root/"int.pem","-days","7","-extfile",root/"int.cnf")

    def certificate(name, dns):
        openssl("req","-new","-newkey","rsa:2048","-nodes","-keyout",root/f"{name}.key","-out",root/f"{name}.csr",
                "-subj",f"/CN={dns}")
        extension = root / "leaf.cnf"
        extension.write_text(f"subjectAltName=DNS:{dns}\nbasicConstraints=CA:FALSE\nextendedKeyUsage=serverAuth\n")
        openssl("x509","-req","-in",root/f"{name}.csr","-CA",root/"int.pem","-CAkey",root/"int.key","-CAcreateserial",
                "-out",root/f"{name}.pem","-days","3","-extfile",extension)
        return {"chain":(root/f"{name}.pem").read_text()+(root/"int.pem").read_text(),"key":(root/f"{name}.key").read_text()}

    first = certificate("first", "*."+DOMAIN)
    new = certificate("second", "*."+DOMAIN)
    wrong = certificate("third", "*.other.example.com")
    checked = []
    original_check = publisher.check
    fail_reload = False

    def shell(command):
        if command[0] == publisher.OPENSSL:
            return original_check(command)
        checked.append(command)
        if fail_reload and command[0] == publisher.SYSTEMCTL:
            raise subprocess.CalledProcessError(1, command)
        return b""

    publisher.check = shell
    publisher.publish(DOMAIN,first)
    current = destination/"current"
    active = current.readlink()
    assert (current/"fullchain.pem").read_text()==first["chain"]
    assert (current/"privkey.pem").stat().st_mode & 0o777 == 0o600
    assert checked == [[publisher.NGINX,"-t"],[publisher.SYSTEMCTL,"reload","nginx"]]
    print("PASS a trusted exact wildcard is installed with a private key and a checked reload")

    assert_error("certificate", lambda: publisher.publish(DOMAIN,wrong))
    assert_error("certificate", lambda: publisher.publish(DOMAIN,first | {"key":new["key"]}))
    publisher.CA_FILE = "/etc/ssl/certs/ca-certificates.crt"
    assert_error("certificate", lambda: publisher.publish(DOMAIN,new))
    publisher.CA_FILE = str(root/"root.pem")
    assert current.readlink()==active
    print("PASS foreign SAN, mismatched key and untrusted chain leave the previous generation active")

    fail_reload = True
    assert_error("reload", lambda: publisher.publish(DOMAIN,new))
    assert current.readlink()==active and (current/"fullchain.pem").read_text()==first["chain"]
    print("PASS a refused reload restores the previous certificate and key together")

    fail_reload = False
    publisher.publish(DOMAIN,new)
    assert current.readlink()!=active and (current/"fullchain.pem").read_text()==new["chain"]
    assert (destination/active).exists()
    print("PASS a subsequent renewal installs the new cert and retains the previous generation")

    assert_error("scope",lambda: publisher.normalize_domain("../../../etc"))
    assert_error("scope",lambda: publisher.normalize_domain("127.0.0.1"))
    assert publisher.normalize_domain(" CRM.Example.com. ")==DOMAIN
    print("PASS installer accepts a normalized DNS base and rejects malformed scope")
