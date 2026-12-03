from pathlib import Path
import http.client
import json
import os
import shutil
import socket
import subprocess
import tempfile
import time

php = os.environ.get("MULTIEMPRESA_TEST_PHP", "php")
source = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix="pme-wildcard-http-") as temp:
    root = Path(temp) / "www"
    state = Path(temp) / "state"
    module = root / "modules/multiempresa"
    state.mkdir()
    shutil.copytree(source, module)
    (module / "config/settings.php").write_text("<?php return ['state_dir'=>" + repr(str(state)) + "];")
    seed = root / "seed.php"
    seed.write_text(r"""<?php
    require __DIR__.'/modules/multiempresa/autoload.php';
    use Multiempresa\Application\{App,CompanyRoutes};
    use Multiempresa\Infrastructure\Schema;
    use Multiempresa\Domain\Id;
    $state = dirname(__DIR__).'/state';
    $settings = [
      'root'=>__DIR__, 'central'=>['dsn'=>'sqlite:'.$state.'/catalog.sqlite','table_prefix'=>'core_multiempresa_'],
      'native_prefix'=>'core_','state_dir'=>$state,'master_key'=>base64_encode(random_bytes(32)),
      'require_https'=>true,'native_url'=>'https://portal.example.com/','base_url'=>'https://portal.example.com/modules/multiempresa/tenant.php'
    ];
    file_put_contents($state.'/installation.php','<?php return '.var_export($settings,true).';');
    $app = new App($settings);Schema::install($app->db,129);
    $app->db->pdo->exec("CREATE TABLE core_modules(module_name TEXT,active INT);INSERT INTO core_modules VALUES('multiempresa',1)");
    $org=Id::new();$app->db->exec("INSERT INTO pme_organizations(id,slug,name,active) VALUES(?,'grupo','Grupo',1)",[$org]);
    foreach (['alfa','beta','gamma'] as $i=>$slug) {
      $id=Id::new();
      $app->db->exec("INSERT INTO pme_companies(id,organization_id,slug,name,mode,table_prefix,storage_identity,secrets,status,created_at) VALUES(?,?,?,?,'database','',?,?,'active',?)",
        [$id,$org,$slug,$slug,$id,$app->vault->seal(['connection'=>['database'=>$slug],'encryption_key'=>$id]),time()]);
      $app->db->exec('INSERT INTO pme_hosts(host,company_id,verified) VALUES(?,?,?)',[$slug.'.crm.example.com',$id,(int)($i<2)]);
      $out[$slug]=['id'=>$id,'key'=>(new CompanyRoutes($app))->key($id)];
    }
    echo json_encode($out);
    """)
    out = json.loads(subprocess.check_output([php, str(seed)]))
    seed.unlink()
    router = root / "index.php"
    router.write_text(r"""<?php
    // BEGIN MULTIEMPRESA BOOTSTRAP
    $_SERVER['HTTPS'] = 'on';
    require __DIR__.'/modules/multiempresa/routing-bootstrap.php';
    echo 'Native principal';
    """)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1",0))
        port=sock.getsockname()[1]
    with subprocess.Popen([php,"-S",f"127.0.0.1:{port}",str(router)],cwd=root,stdout=subprocess.DEVNULL,stderr=(state/"http.log").open("w")) as server:
        def request(host,path):
            client=http.client.HTTPConnection("127.0.0.1",port,timeout=4)
            try:
                client.request("GET",path,headers={"Host":host})
                response=client.getresponse()
                return response.status, response.read().decode(), dict(response.getheaders())
            finally:
                client.close()
        try:
            for _ in range(20):
                try:
                    request("portal.example.com","/")
                    break
                except OSError:
                    time.sleep(.05)
            code,body,_=request("portal.example.com:443","/")
            assert code==200 and 'Native principal' in body
            print("PASS principal remains reachable with the standard explicit port")
            code,body,_=request("ghost.crm.example.com","/")
            assert code==421 and 'Native principal' not in body
            print("PASS wildcard host unknown to the catalog cannot reach principal")
            code,body,_=request("ghost.crm.example.com","/__pme_domain_check")
            assert code==421
            print("PASS unknown host cannot obtain origin proof")
            code,body,headers=request("Gamma.crm.example.com:443","/__pme_domain_check?challenge="+"a"*32)
            assert code==200 and len(json.loads(body)["proof"])==64 and "no-store" in headers["Cache-Control"]
            first=json.loads(body)["proof"]
            code,body,_=request("gamma.crm.example.com","/__pme_domain_check?challenge="+"b"*32)
            assert code==200 and json.loads(body)["proof"]!=first
            print("PASS pending host signs a fresh host-specific challenge")
            assert request("gamma.crm.example.com","/__pme_domain_check?challenge[]=bad")[0]==400
            print("PASS malformed proof request is rejected")
            assert request("gamma.crm.example.com","/admin")[0]==421
            print("PASS pending hostname cannot open tenant login")
            for slug in ("alfa", "beta"):
                code,_,headers=request(slug+".crm.example.com","/admin")
                assert code in (302,303) and headers["Location"].startswith("https://"+slug+".crm.example.com/__pme/start")
                code,_,headers=request(slug+".crm.example.com","/__pme/start")
                assert code in (302,303) and ("company="+out[slug]["id"]+"&") in headers["Location"]
                assert "Domain=" not in headers["Set-Cookie"] and "secure" in headers["Set-Cookie"].lower()
            print("PASS each verified hostname selects its own login and host-only SSO cookie")
            assert request("alfa.crm.example.com","/o/grupo/e/beta/admin")[0]==403
            print("PASS company hostname cannot select another company")
            code,_,headers=request("portal.example.com","/"+out["gamma"]["key"]+"/admin")
            assert code in (302,303) and headers["Location"].startswith("https://portal.example.com/"+out["gamma"]["key"])
            print("PASS short address remains usable for a pending company hostname")
            print("RESULT 9 HTTP checks passed")
        finally:
            server.terminate()
