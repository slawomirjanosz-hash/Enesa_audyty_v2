// Requires Playwright, PHP with Composer dependencies, and BROWSER_EXECUTABLE.
// PDF_PREVIEW_FIXTURES optionally provides cached PDF.js assets and sample.pdf.
const {chromium}=require('playwright');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
(async()=>{
 const dir=process.env.PDF_PREVIEW_FIXTURES||'storage/app/pdf-preview-tests';
 fs.mkdirSync(dir,{recursive:true});
 const sample=path.join(dir,'sample.pdf');
 const pdf=fs.existsSync(sample)?fs.readFileSync(sample):execFileSync(process.env.PHP_BINARY||'php',['-r',"require 'vendor/autoload.php'; $pdf=new Dompdf\\Dompdf(); $pdf->loadHtml('<h1>PDF page 1</h1><div style=\"page-break-before:always\"><h1>Page 2</h1></div>'); $pdf->render(); echo $pdf->output();"]);
 const large=execFileSync(process.env.PHP_BINARY||'php',['-r',"require 'vendor/autoload.php'; $pdf=new Dompdf\\Dompdf(); $html=''; for($i=1;$i<=20;$i++){$html.='<div style=\"page-break-before:'.($i===1?'auto':'always').'\"><h1>Page '.$i.'</h1></div>';}$pdf->loadHtml($html);$pdf->render();echo $pdf->output();"]);
 let partial=fs.readFileSync('resources/views/partials/pdf-preview.blade.php','utf8').replace(/@(?:end)?once/g,'').replace(/\{\{\s*asset\('([^']+)'\)\s*\}\}/g,'/$1').replace(/\?v=\{\{[^}]+\}\}/g,'');
 const manifest=JSON.parse(fs.readFileSync('public/build/manifest.json','utf8'));
 partial=partial.replace("@vite('resources/js/pdf-library.js')", `<script type="module" src="/build/${manifest['resources/js/pdf-library.js'].file}"></script>`);
 const browser=await chromium.launch({executablePath:process.env.BROWSER_EXECUTABLE,headless:true});
 try{
 const page=await browser.newPage({viewport:{width:1440,height:1000}}),requests=[],errors=[];
 page.on('pageerror',e=>errors.push(e.message));
 const fixture=`<meta name="viewport" content="width=device-width,initial-scale=1"><style>body{min-height:3000px}</style><a data-pdf-preview data-pdf-title="Raport klienta" href="/sample">Podgląd</a><a href="/word" id="word">Word</a><a href="/sample" id="direct" download>Pobierz</a><form data-pdf-preview action="/generate" method="post"><input name="_token" value="test"><input name="preview" value="1"><button name="format" value="pdf">Podgląd formularza</button></form><form id="blocked" data-pdf-preview action="/blocked" onsubmit="event.preventDefault()"><button>Nie wysyłaj</button></form>${partial}`;
 await page.route('**/*',async r=>{
  const u=new URL(r.request().url());
  if(u.hostname==='cdn.jsdelivr.net'){
   const cached=path.join(dir,u.pathname.endsWith('pdf.worker.min.js')?'pdf.worker.min.js':'pdf.min.js');
   return fs.existsSync(cached)?r.fulfill({path:cached,contentType:'text/javascript'}):r.continue();
  }
  if(u.pathname.startsWith('/css/')||u.pathname.startsWith('/js/'))return r.fulfill({path:path.join(process.cwd(),'public',u.pathname)});
  if(u.pathname.startsWith('/build/'))return r.fulfill({path:path.join(process.cwd(),'public',u.pathname),contentType:'text/javascript'});
  if(u.pathname==='/large')return r.fulfill({contentType:'application/pdf',body:large});
  if(u.pathname==='/sample'||u.pathname==='/generate'||u.pathname==='/slow'){
   requests.push({url:u.pathname,method:r.request().method(),body:r.request().postData()});
   if(u.pathname==='/slow')await new Promise(resolve=>setTimeout(resolve,300));
   return r.fulfill({contentType:'application/pdf',headers:{'Content-Disposition':'attachment; filename="raport.pdf"'},body:pdf}).catch(()=>{});
  }
  if(u.pathname==='/denied')return r.fulfill({status:403,body:'Forbidden'});
  if(u.pathname==='/html')return r.fulfill({contentType:'text/html',body:'<script>bad()</script>Login'});
  return r.fulfill({contentType:'text/html; charset=utf-8',body:fixture});
 });
 await page.goto('http://localhost/');
 await page.locator('a[data-pdf-preview]').click();await page.waitForFunction(()=>document.querySelectorAll('#pdf-canvas-container canvas').length>=1);
 assert.equal(await page.locator('#pdf-modal-title').textContent(),'Raport klienta');
 assert.equal(await page.locator('#pdf-modal-download').getAttribute('download'),'raport.pdf');
 const first=page.locator('canvas').first();assert.ok(await first.evaluate(el=>el.width>0&&el.height>0));
 await page.screenshot({path:path.join(dir,'desktop.png')});
 const dl=page.waitForEvent('download');await page.locator('#pdf-modal-download').click();assert.equal((await dl).suggestedFilename(),'raport.pdf');assert.equal(requests.length,1,'download uses same bytes without repeating generation');
 await page.locator('[data-pdf-close]').click();assert.equal(await page.locator('#pdf-modal').isVisible(),false);assert.equal(await page.locator('canvas').count(),0);
 await page.locator('form[action="/generate"] button').click();await page.waitForFunction(()=>document.querySelectorAll('canvas').length>=1);assert.equal(requests.at(-1).method,'POST');assert.match(requests.at(-1).body,/name="preview"\r\n\r\n1/);assert.match(requests.at(-1).body,/name="format"\r\n\r\npdf/);
 await page.setViewportSize({width:844,height:390});await page.screenshot({path:path.join(dir,'landscape.png')});const modal=await page.locator('.pdf-preview-window').boundingBox();assert.ok(modal.height<=374);assert.ok(await page.locator('#pdf-canvas-container').evaluate(el=>el.scrollHeight>el.clientHeight));
 await page.locator('[data-pdf-close]').click();const count=requests.length;await page.locator('#blocked button').click();assert.equal(requests.length,count);
 await page.evaluate(()=>{scrollTo(0,600);openPdfModal('/sample','Przewijanie');});await page.waitForFunction(()=>document.querySelectorAll('canvas').length>=1);
 assert.equal(await page.locator('body').evaluate(el=>el.classList.contains('task-modal-scroll-locked')),true);
 await page.locator('[data-pdf-close]').click();await page.waitForFunction(()=>!document.body.classList.contains('task-modal-scroll-locked'));assert.equal(await page.evaluate(()=>scrollY),600);
 await page.evaluate(()=>{openPdfModal('/slow','Stary');openPdfModal('/sample','Aktualny');});await page.waitForFunction(()=>document.querySelectorAll('canvas').length>=1);await page.waitForTimeout(450);assert.equal(await page.locator('#pdf-modal-title').textContent(),'Aktualny');assert.ok(await page.locator('canvas').count()<=2);
 await page.evaluate(()=>openPdfModal('/denied','Brak dostępu'));await page.getByRole('alert').waitFor();assert.match(await page.getByRole('alert').textContent(),/Nie masz dostępu/);
 await page.evaluate(()=>openPdfModal('/html','Sesja'));await page.getByRole('alert').waitFor();assert.equal(await page.locator('#pdf-canvas-container script').count(),0);assert.equal(await page.locator('#pdf-modal-download').isVisible(),false);
 await page.evaluate(()=>{openPdfModal('/slow','Zamknięty');closePdfModal();});await page.waitForTimeout(500);assert.equal(await page.locator('canvas').count(),0);assert.equal(await page.locator('#pdf-modal').isVisible(),false);
 assert.deepEqual(errors,[]);
 await page.evaluate(()=>openPdfModal('/large','Duży PDF'));
 await page.waitForFunction(()=>document.querySelectorAll('.pdf-preview-page').length===20&&document.querySelectorAll('canvas').length>0);
 assert.ok(await page.locator('canvas').count()<8,'large PDFs retain only nearby bitmaps');
 await page.locator('#pdf-canvas-container').evaluate(el=>{el.scrollTop=el.scrollHeight;});
 await page.locator('canvas[aria-label="Strona 20 z 20"]').waitFor();
 assert.ok(await page.locator('canvas').count()<8,'old bitmaps are released while scrolling');
 await page.locator('[data-pdf-close]').click();
 assert.equal(await page.locator('canvas').count(),0);
 console.log('PASS real two-page PDF, GET/POST, original download bytes, landscape, denied/session errors, stale request cancellation, close cleanup, validation');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
