import http.client, http.cookies, json, subprocess
from urllib.parse import parse_qs, urlsplit, urlencode


def get(path, cookies):
    conn = http.client.HTTPConnection('127.0.0.1',8150,timeout=15)
    conn.request('GET',path,headers={'Host':'staff.example.test','Cookie':'; '.join(k+'='+v for k,v in cookies.items())})
    res=conn.getresponse()
    for key,value in res.getheaders():
        if key.lower()=='set-cookie':
            for k,m in http.cookies.SimpleCookie(value).items():
                cookies[k]=m.value
    data=res.read()
    conn.close()
    if res.status>=500:
        raise AssertionError((res.status,data[:400]))
    return res.status,res.getheader('Location'),data


def login(app,subject='511',issued=None,bad_nonce=False):
    cookies={}
    path='/staff-identity/'+app
    status,location,_=get(path,cookies)
    assert status==302 and location.startswith('https://issuer.example.test/oauth/authorize?'),status
    params=parse_qs(urlsplit(location).query)
    assert params['scope']==['openid'] and params['code_challenge_method']==['S256']
    assert 'client_secret' not in params
    code='.'.join([app, 'bad' if bad_nonce else params['nonce'][0],params['code_challenge'][0],subject,issued or app])
    callback=path+'/callback?'+urlencode({'state':params['state'][0],'code':code})
    prior=cookies.copy()
    status,target,_=get(callback,cookies)
    assert get(callback,prior)[0]==403
    if subject not in ['511','777','888'] or issued or bad_nonce:
        assert status==403,status
        return
    assert status==303 and target=='https://staff.example.test/'+('crm' if app=='crm' else ('wp-admin' if subject in ['777','888'] else 'manage'))+'/',(status,target)
    return cookies


def access(cookies):
    return json.loads(get('/fixture-check',cookies)[2])


assert b'Sign in with Pera Identity' in get('/login/',{})[2]
login('crm',subject='999')
login('crm',issued='website')
login('crm',bad_nonce=True)
crm=login('crm')
website=login('website')
assert access(crm)==[2,True,False,False],access(crm)
assert access(website)==[2,False,True,True],access(website)
subprocess.run(['wp','option','update','fixture_revoked','crm'],check=True)
assert access(crm)[0]==0 and access(website)[0]==2
subprocess.run(['wp','option','delete','fixture_revoked'],check=True)
assert access(crm)[0]==0
crm=login('crm')
subprocess.run(['wp','plugin','deactivate','pera-identity'],check=True)
assert access(crm)[0]==0 and access(website)[0]==0
assert b'Sign in with Pera Identity' not in get('/login/',{})[2]
assert b'wp-submit' in get('/login/',{})[2]
subprocess.run(['wp','plugin','activate','pera-identity'],check=True)
crm=login('crm')
website=login('website')
subprocess.run(['wp','pera-identity','unlink','2'],check=True)
assert access(crm)[0]==0 and access(website)[0]==0
# Use the private CI copy only. No DNS requests or production clients.
from pathlib import Path
Path('managed.fixture').touch()
subprocess.run(['wp','eval',r'''
wp_set_current_user(1);
$_SERVER["HTTPS"]="on";
$_SERVER["REQUEST_METHOD"]="POST";
foreach (["crm","website"] as $app) {
    $_POST=["_wpnonce"=>wp_create_nonce("pera_pair"),"app"=>$app,"pairing"=>str_repeat("a",48)];
    $_REQUEST=$_POST;
    ob_start();
    \Pera\Identity\Connections::page();
    $out=ob_get_clean();
    if (!str_contains($out,'Saved.')) WP_CLI::error('Pairing did not save.');
    if (!\Pera\Identity\Connections::config($app)) exit(1);
}
'''],check=True)
subprocess.run(['wp','eval',r'if(!\Pera\Identity\Provider::config("crm")) WP_CLI::error("Cannot reload CRM client");'],check=True)
advisor=login('crm','777')
publisher=login('website','777')
assert access(advisor)==[3,True,False,False],access(advisor)
assert access(publisher)==[3,False,True,True],access(publisher)
assert json.loads(get('/fixture-caps',publisher)[2])==[True,True,False,False]
assert json.loads(get('/fixture-caps',advisor)[2])==[False,False,False,False]
subprocess.run(['wp','option','update','fixture_revoked','website'],check=True)
assert access(publisher)[0]==0 and access(advisor)[0]==3
# Site owners approve a scoped profile without converting their recovery login.
subprocess.run(['wp','eval',r'''
wp_set_password("fixture-owner-only",1);
wp_set_current_user(1);
update_option("fixture_owner",1);
delete_option("fixture_revoked");
$_SERVER["HTTPS"]="on";
$_SERVER["REQUEST_METHOD"]="POST";
foreach (["incorrect","fixture-owner-only"] as $password) {
    $_POST=["_wpnonce"=>wp_create_nonce("pera_pair"),"confirm"=>"owner","subject"=>"888","local_password"=>$password];
    $_REQUEST=$_POST;
    ob_start();
    \Pera\Identity\Connections::page();
    $out=ob_get_clean();
    if (str_contains($out,"Approved for 10 minutes") !== ($password==="fixture-owner-only")) WP_CLI::error("Unexpected owner approval");
}
'''],check=True)
owner_crm=login('crm','888')
owner_web=login('website','888')
assert access(owner_crm)==[4,True,False,False],access(owner_crm)
assert access(owner_web)==[4,False,True,True],access(owner_web)
assert not json.loads(get('/fixture-caps',owner_web)[2])[2]
subprocess.run(['wp','option','update','fixture_demoted','1'],check=True)
assert access(owner_web)[0]==0 and access(owner_crm)[0]==0
subprocess.run(['wp','eval',r'if(!user_can(1,"manage_options") || get_user_meta(1,"_pera_identity_only",true)) WP_CLI::error("Admin changed");'],check=True)
print('WordPress staff SSO checks passed')
