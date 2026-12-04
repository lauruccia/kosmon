const fs=require('node:fs');const cp=require('node:child_process');
const base='851f9cd';
fs.mkdirSync('work',{recursive:true});
const existing=['app/Http/Controllers/PortalController.php','resources/views/partials/dashboard-presentation-styles.blade.php','resources/views/partials/customer-navigation-styles.blade.php','resources/views/partials/admin-navigation-styles.blade.php','resources/views/portal/dashboard.blade.php','resources/views/portal/movements.blade.php'];
const added=['resources/views/partials/portal-visual-styles.blade.php','resources/views/partials/dashboard-presentation-script.blade.php','resources/views/partials/movement-presentation-styles.blade.php','resources/views/partials/movement-preview-data.blade.php','resources/views/partials/movement-preview-dialog.blade.php'];
// Add dependencies before callers. The controller change only passes existing statistics to the view.
const payload={};
for(const p of added)payload[p]={mode:'new',content:fs.readFileSync(p,'utf8').replace(/\r\n/g,'\n')};
for(const p of existing){
 const original=cp.execFileSync('git',['show',base+':'+p],{encoding:'utf8'}).replace(/\r\n/g,'\n');
 const diff=cp.execFileSync('git',['diff','--no-ext-diff','--unified=3',base,'--',p],{encoding:'utf8'}).replace(/\r\n/g,'\n');
 const hunks=[];let before=null,after=null;
 for(const line of diff.split('\n')){
  if(line.startsWith('@@')){if(before!==null)hunks.push([before,after]);before='';after='';continue;}
  if(before===null||line.startsWith('\\ No newline'))continue;
  if(line.startsWith(' ')){before+=line.slice(1)+'\n';after+=line.slice(1)+'\n';}
  else if(line.startsWith('-'))before+=line.slice(1)+'\n';
  else if(line.startsWith('+'))after+=line.slice(1)+'\n';
 }
 if(before!==null)hunks.push([before,after]);
 if(!hunks.length)throw Error('Patch vuota '+p);
 let result=original;for(const [a,b] of hunks){if(result.split(a).length!==2)throw Error('Blocco ambiguo '+p);result=result.replace(a,b);}
 if(result!==fs.readFileSync(p,'utf8').replace(/\r\n/g,'\n'))throw Error('Patch diversa dal file '+p);
 payload[p]={mode:'patch',hunks};
}
let template=fs.readFileSync('aggiorna-correzioni-portale.php','utf8').replace(/\r\n/g,'\n')
 .replaceAll('km_portal_fix','km_ui_refresh').replaceAll('KM_PORTAL_FIX','KM_UI_REFRESH');
template=template.replace(/const KM_UI_REFRESH_PAYLOAD = '[^']*';/,"const KM_UI_REFRESH_PAYLOAD = '"+Buffer.from(JSON.stringify(payload)).toString('base64')+"';");
template=template.replace(/\['resources\/views\/portal\/dashboard\.blade\.php','app\/Http\/Controllers\/BalanceAlertController\.php','app\/Http\/Controllers\/TwoFactorController\.php','app\/Support\/PortalAccountContext\.php'\]/,JSON.stringify(Object.keys(payload)).replaceAll('"',"'"));
template=template.replaceAll('correzioni-portale','restyling-portale').replaceAll('portal.corrections_applied','portal.ui_refresh_applied').replaceAll('portal.corrections_rolled_back','portal.ui_refresh_rolled_back')
 .replaceAll('nuova correzioni portale','restyling del portale').replaceAll('correzioni portale','restyling del portale').replaceAll('Correzioni portale','Restyling del portale').replaceAll('Correzioni applicate.','Restyling applicato.')
 .replaceAll('quattro file noti','undici file noti').replaceAll('Un aggiornamento aggiornamento','Un aggiornamento')
 .replaceAll('Il layout contiene modifiche incompatibili o un blocco ambiguo. Nessun aggiornamento forzato.','Un file contiene modifiche incompatibili o manca il primo restyling dashboard. Nessun aggiornamento forzato.');
template=template.replace('Corregge il totale KYCard nella dashboard, gli avvisi saldo per privati e delegati e il profilo nella pagina Sicurezza. Quattro file applicativi, nessuna migration e nessuna modifica ai saldi.', 'Uniforma la presentazione del portale, semplifica dashboard e filtri dei movimenti e aggiunge un dettaglio laterale di sola lettura. Nessuna migration e nessuna modifica a saldi, permessi o pagamenti. Richiede il primo pacchetto dashboard già installato.');
// Parse every proposed PHP/Blade file before touching live targets.
template=template.replace('    $backup = $private.',`    foreach ($rows as $relative => $row) {
        $php = str_ends_with($relative, '.blade.php') ? app('blade.compiler')->compileString($row['after']) : $row['after'];
        token_get_all($php, TOKEN_PARSE);
    }
    $backup = $private.`);
// Keep temporary names specific and recognizable during support.
template=template.replaceAll("'.sidebar-'","'.km-ui-'");
fs.writeFileSync('aggiorna-restyling-portale.php',template);
fs.writeFileSync('work/ui-refresh-payload.json',JSON.stringify(payload,null,2));
console.log('Pacchetto PHP generato: '+Object.keys(payload).length+' file, dipendenze prima delle viste.');
