'use strict';
(() => {
  const form=document.getElementById('settlement'); if(!form)return;
  const family=document.getElementById('family');const inputs=[...form.querySelectorAll('input[name="components[]"]')];
  const refresh=()=>{let cents=0n,count=0;for(const el of inputs){el.disabled=el.dataset.family!==family.value;if(el.disabled)el.checked=false;if(el.checked){cents+=BigInt(el.dataset.cents);count++;}}
    document.getElementById('selected-total').textContent=`Selected ${count} · ₱${(cents/100n).toLocaleString('en-PH')}.${String(cents%100n).padStart(2,'0')}`;
    form.querySelector('button[type="submit"]').disabled=count===0||count>500;
  };
  family.addEventListener('change',refresh);inputs.forEach(el=>el.addEventListener('change',refresh));
  document.getElementById('select-all').addEventListener('click',()=>{let n=0;inputs.forEach(el=>{el.checked=el.dataset.family===family.value&&n++<500;});refresh();});
  document.getElementById('clear').addEventListener('click',()=>{inputs.forEach(el=>el.checked=false);refresh();});refresh();
})();
