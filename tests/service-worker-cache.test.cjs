const {test}=require('node:test');const assert=require('node:assert/strict');const vm=require('node:vm');const fs=require('node:fs');
function worker(){
 const handlers={},written=[],removed=[],fetched=[];let offline=false;
 const offlineResponse=new Response('Pagina offline neutra');
 const cache={match:async()=>undefined,put:async(...args)=>written.push(args),addAll:async()=>{}};
 const context={URL,URLSearchParams,Map,Response,DOMException,setTimeout,console,
  self:{location:{origin:'https://kmoney.test'},addEventListener:(name,fn)=>handlers[name]=fn,skipWaiting:async()=>{},clients:{claim:async()=>{}},registration:{}},
  caches:{open:async()=>cache,keys:async()=>['kmoney-v1-pages','kmoney-v5-pages','kmoney-v5-static','kmoney-v6-static','altro-sito'],delete:async key=>removed.push(key),match:async()=>offlineResponse},
  fetch:async(request,options)=>{fetched.push({url:request.url,options});if(offline)throw Error('offline');return new Response('Pagina aggiornata');}
 };
 vm.runInNewContext(fs.readFileSync('public/sw.js','utf8'),context);
 return {handlers,written,removed,fetched,setOffline:()=>offline=true,offlineResponse};
}
for(const pathname of ['/dashboard','/invia','/incassa','/fido','/ordini','/mlm/guadagni','/shop','/admin/users']){
 test('HTML sempre live e mai in cache: '+pathname,async()=>{
  const sw=worker();let result;
  sw.handlers.fetch({request:{method:'GET',mode:'navigate',url:'https://kmoney.test'+pathname,headers:new Headers({accept:'text/html'})},respondWith:p=>result=p});
  assert.equal(await (await result).text(),'Pagina aggiornata');assert.equal(sw.written.length,0);assert.equal(sw.fetched[0].options.cache,'no-store');
 });
}
test('senza rete mostra la pagina offline, mai saldi o token memorizzati',async()=>{
 const sw=worker();sw.setOffline();let result;sw.handlers.fetch({request:{method:'GET',mode:'navigate',url:'https://kmoney.test/dashboard',headers:new Headers({accept:'text/html'})},respondWith:p=>result=p});
 assert.equal(await result,sw.offlineResponse);assert.equal(sw.written.length,0);
});
test('attivazione elimina le vecchie cache preservando quelle estranee',async()=>{
 const sw=worker();let task;sw.handlers.activate({waitUntil:p=>task=p});await task;
 assert.deepEqual(sw.removed.sort(),['kmoney-v1-pages','kmoney-v5-pages','kmoney-v5-static']);
});
test('POST finanziarie e richieste di altri domini non vengono intercettate',()=>{
 const sw=worker();let intercepted=false;
 for(const request of [{method:'POST',url:'https://kmoney.test/invia'},{method:'GET',url:'https://altro.test/pagina'}])sw.handlers.fetch({request,respondWith:()=>intercepted=true});
 assert.equal(intercepted,false);
});
test('gli asset statici mantengono la cache e gli handler esistenti sono presenti',async()=>{
 const sw=worker();let result;sw.handlers.fetch({request:{method:'GET',mode:'no-cors',url:'https://kmoney.test/build/assets/app.css',headers:new Headers({accept:'text/css'})},respondWith:p=>result=p});
 await result;assert.equal(sw.written.length,1);for(const name of ['push','notificationclick','paymentrequest','canmakepayment','message'])assert.equal(typeof sw.handlers[name],'function');
});
