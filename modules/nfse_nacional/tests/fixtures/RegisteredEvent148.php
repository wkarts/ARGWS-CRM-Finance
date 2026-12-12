<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }

use NfseNacional\{Certificate, XmlSigner};

/** Synthetic reference signer, using the W3C XMLDSig profile and fresh local keys. */
function sign148(string $xml,Certificate $certificate,string $hash='sha256',bool $exclusive=false): string {
    $doc=XmlSigner::loadSafe($xml);$xp=new DOMXPath($doc);$xp->registerNamespace('n',XmlSigner::NFSE_NS);$xp->registerNamespace('ds','http://www.w3.org/2000/09/xmldsig#');
    foreach($xp->query('/n:evento/ds:Signature') as $node){$node->parentNode->removeChild($node);}
    $info=$xp->query('/n:evento/n:infEvento')->item(0);$ds='http://www.w3.org/2000/09/xmldsig#';
    $c14n=$exclusive?'http://www.w3.org/2001/10/xml-exc-c14n#':'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';
    $add=function(DOMElement $parent,string $name,?string $text=null)use($doc,$ds){$node=$doc->createElementNS($ds,$name);if($text!==null){$node->appendChild($doc->createTextNode($text));}$parent->appendChild($node);return $node;};
    $signature=$add($doc->documentElement,'Signature');$signed=$add($signature,'SignedInfo');
    $add($signed,'CanonicalizationMethod')->setAttribute('Algorithm',$c14n);
    $add($signed,'SignatureMethod')->setAttribute('Algorithm',$hash==='sha1'?$ds.'rsa-sha1':'http://www.w3.org/2001/04/xmldsig-more#rsa-'.$hash);
    $reference=$add($signed,'Reference');$reference->setAttribute('URI','#'.$info->getAttribute('Id'));
    $transforms=$add($reference,'Transforms');$add($transforms,'Transform')->setAttribute('Algorithm',$ds.'enveloped-signature');$add($transforms,'Transform')->setAttribute('Algorithm',$c14n);
    $add($reference,'DigestMethod')->setAttribute('Algorithm',$hash==='sha1'?$ds.'sha1':'http://www.w3.org/2001/04/xmlenc#'.$hash);
    $add($reference,'DigestValue',base64_encode(hash($hash,$info->C14N($exclusive,false),true)));
    $sig='';if(!openssl_sign($signed->C14N($exclusive,false),$sig,$certificate->privateKeyPem(),$hash)){throw new RuntimeException('Signature fixture');}
    $add($signature,'SignatureValue',base64_encode($sig));$ki=$add($signature,'KeyInfo');$x509=$add($ki,'X509Data');
    $add($x509,'X509Certificate',preg_replace('/-----[^-]+-----|\s/','',$certificate->certificatePem()));return $doc->saveXML();
}
function response148(array $items,string $env): array {
    $lot=[];foreach($items as $item){$lot[]=['NSU'=>$item['nsu'],'TipoDocumento'=>$item['type']==='event'?'EVENTO':'NFSE','ChaveAcesso'=>$item['access_key'],'ArquivoXml'=>base64_encode(gzencode($item['xml']))];}
    return ['status'=>200,'headers'=>[],'body'=>json_encode(['TipoAmbiente'=>$env==='1'?'PRODUCAO':'HOMOLOGACAO','StatusProcessamento'=>$lot?'DOCUMENTOS_LOCALIZADOS':'NENHUM_DOCUMENTO_LOCALIZADO','Erros'=>[],'Alertas'=>[],'LoteDFe'=>$lot])];
}
