'use strict';
const allocationForm=document.getElementById('finance-allocation');
if(allocationForm){
    const host=document.getElementById('allocation-lines');
    const exactCents=value=>{if(!/^\d+(?:\.\d{1,2})?$/.test(value))throw new Error('Use an exact positive amount with at most two decimal places.');const [a,b='']=value.split('.');const result=Number(a)*100+Number((b+'00').slice(0,2));if(!Number.isSafeInteger(result)||result<=0)throw new Error('Invalid allocation amount.');return result;};
    // Search by either code or name. Keep an explicitly selected value through filtering.
    // Only real server-rendered option values may be submitted; search text is never submitted.
    const wireUacsPicker=(picker,required=false)=>{
        const search=picker.querySelector('[data-uacs-search]'), select=picker.querySelector('[data-uacs-select]');
        const count=picker.querySelector('[data-uacs-count]');
        const options=[...select.options].map(option=>option.cloneNode(true));
        const normalize=value=>String(value||'').normalize('NFKD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
        const filter=()=>{
            const selected=select.value;
            const tokens=normalize(search.value).trim().split(/\s+/).filter(Boolean);
            const matched=options.filter(o=>o.value&&tokens.every(t=>normalize(o.textContent).includes(t)));
            const visible=options.filter(o=>!o.value||o.value===selected||matched.includes(o));
            select.replaceChildren(...visible.map(o=>o.cloneNode(true)));
            select.value=visible.some(o=>o.value===selected)?selected:'';
            count.textContent=matched.length+' matching account'+(matched.length===1?'':'s')+(selected&&!matched.some(o=>o.value===selected)?' · current selection retained':'');
            select.title=select.selectedOptions[0]?.textContent||'';
        };
        select.required=required;
        search.addEventListener('input',filter);
        search.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key==='ArrowDown'){event.preventDefault();select.focus();}});
        select.addEventListener('change',filter);
        filter();
        return {search,select,filter};
    };
    const add=line=>{
        const row=document.getElementById('allocation-row').content.firstElementChild.cloneNode(true);
        const source=row.querySelector('[data-source]');
        const manualHost=row.querySelector('[data-manual-label]');
        const picker=wireUacsPicker(manualHost.querySelector('[data-uacs-picker]'));
        const syncSource=()=>{const manual=source.value.endsWith(':MANUAL');manualHost.hidden=!manual;picker.search.disabled=!manual;picker.select.disabled=!manual;picker.select.required=manual;};
        source.addEventListener('change',syncSource);
        row.querySelector('[data-remove]').addEventListener('click',()=>row.remove());
        if(line){
            const options=[...source.options];const match=options.find(o=>{const [kind,id,index,uacs]=o.value.split(':');return kind===line.kind&&(Number(id)>0?Number(id)===Number(line.source_id):uacs===line.uacs_code&&(line.accounting_line_index===undefined||Number(index)===Number(line.accounting_line_index)));});
            if(match)source.value=match.value;
            // Restore an existing manual draft choice by its exact active code. Never fall back
            // from an unresolved durable source ID or an explicitly indexed accounting line.
            else if(line.kind==='GROSS'&&!Number(line.source_id)&&!Number(line.accounting_line_index)&&line.uacs_code){
                const manual=options.find(o=>o.value==='GROSS:0::MANUAL');
                if(manual){source.value=manual.value;picker.select.value=String(line.uacs_code);picker.filter();}
            }
            row.querySelector('[data-download]').value=line.download_id==null?'':String(line.download_id);row.querySelector('[data-amount]').value=(line.cents/100).toFixed(2);row.querySelector('[data-evidence]').value=line.evidence||line.evidence_reference||'';
        }
        syncSource();
        host.append(row);
    };
    document.getElementById('allocation-add').addEventListener('click',()=>add());
    const debitHost=document.getElementById('accounting-debits');
    if(debitHost){
        const wireDebit=row=>{wireUacsPicker(row.querySelector('[data-uacs-picker]'),true);row.querySelector('[data-debit-remove]').addEventListener('click',()=>row.remove());};
        [...debitHost.children].forEach(wireDebit);
        document.getElementById('debit-add').addEventListener('click',()=>{const row=document.getElementById('debit-row').content.firstElementChild.cloneNode(true);wireDebit(row);debitHost.append(row);});
    }
    const plan=document.getElementById('allocation-plan');if(plan){for(const line of JSON.parse(plan.textContent))add(line);}else add();
    allocationForm.addEventListener('submit',async event=>{
        event.preventDefault();const button=allocationForm.querySelector('[type=submit]');button.disabled=true;const status=document.getElementById('finance-status');
        try{
            const body=Object.fromEntries(new FormData(allocationForm));for(const key of ['organization_id','dv_id','bank_account_id','expected_version','expected_allocation_id','expected_accounting_version'])if(key in body)body[key]=Number(body[key]);
            if('historical_review' in body)body.historical_review=true;
            if('replace_allocation' in body)body.replace_allocation=true;
            body.lines=[...host.querySelectorAll('.allocation-row')].map(row=>{const [kind,id,index,uacs]=row.querySelector('[data-source]').value.split(':');const line={kind,download_id:Number(row.querySelector('[data-download]').value),cents:exactCents(row.querySelector('[data-amount]').value),evidence:row.querySelector('[data-evidence]').value.trim()||String(body.evidence_reference||'').trim()};if(debitHost&&kind==='GROSS')line.uacs_code=uacs==='MANUAL'?row.querySelector('[data-manual]').value:uacs;else if(Number(id)>0)line.source_id=Number(id);else{line.uacs_code=uacs==='MANUAL'?row.querySelector('[data-manual]').value:uacs;if(index!=='')line.accounting_line_index=Number(index);}return line;});
            if(debitHost)body.accounting=[...debitHost.querySelectorAll('.accounting-debit')].map(row=>({uacs_code:row.querySelector('[data-debit-uacs]').value,debit:(exactCents(row.querySelector('[data-debit-amount]').value)/100).toFixed(2),credit:'0.00'}));
            if(!body.lines.length)throw new Error('Add at least one explicit source allocation.');
            for(const row of host.querySelectorAll('.allocation-row')){
                const source=row.querySelector('[data-source]');
                if(source.value.endsWith(':MANUAL')){
                    const select=row.querySelector('[data-manual]');
                    if(!select.value||!/^\d{10}$/.test(select.value)||!select.selectedOptions.length)throw new Error('Select an active debit UACS from the dropdown.');
                }
            }
            const response=await fetch('index.php?route='+allocationForm.dataset.route,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':allocationForm.dataset.csrf,'X-Idempotency-Key':allocationForm.dataset.requestKey+'-'+(allocationForm.dataset.sequence||'0')},body:JSON.stringify(body)});
            const payload=await response.json();if(!response.ok)throw new Error(payload.error||'Allocation save failed');
            status.textContent=allocationForm.dataset.route.endsWith('.plan')?'Plan saved. Return to the DV final review, refresh and use the selected bank. Capacity is reserved only when finalization succeeds.':'Explicit historical attribution saved with review evidence.';
            allocationForm.dataset.sequence=String(Number(allocationForm.dataset.sequence||'0')+1);
            if(payload.data.version_id)allocationForm.elements.expected_version.value=payload.data.version_id;
            if(payload.data.id&&allocationForm.elements.expected_allocation_id)allocationForm.elements.expected_allocation_id.value=payload.data.id;
            if(debitHost){status.textContent='Accounting correction and source revision saved. Cash and original payment dates are preserved.';const url=new URL(location.href);url.searchParams.delete('mode');location.assign(url);}
        }catch(error){status.textContent=error.message;}finally{button.disabled=false;}
    });
}
