<script>
(() => {
    const modal=document.getElementById('finance-import-modal'), form=document.getElementById('finance-import-form');
    const preview=document.getElementById('finance-import-preview'), message=document.getElementById('finance-import-message');
    const save=document.getElementById('finance-import-save'), compare=document.getElementById('finance-import-compare');
    let token=null, busy=false;
    const selected=()=>Array.from(preview.querySelectorAll('.finance-import-choice:checked:not(:disabled)'),input=>Number(input.value));
    const update=()=>{
        const count=selected().length, all=preview.querySelector('#finance-import-all');
        save.disabled=busy || !token || !count;save.textContent=`Impor Data Pilihan (${count})`;
        if(all){const total=preview.querySelectorAll('.finance-import-choice:not(:disabled)').length;all.checked=count>0 && count===total;all.indeterminate=count>0 && count<total;}
    };
    const status=(text,error=false)=>{message.className=error?'alert alert-danger':'alert alert-info';message.textContent=text;};
    const send=async(url,options)=>{
        const response=await fetch(url,{...options,headers:{Accept:'application/json','X-CSRF-TOKEN':@json(csrf_token()),...(options.headers || {})}});
        if(!(response.headers.get('content-type') || '').includes('application/json')) throw new Error('Server tidak mengembalikan data. Muat ulang halaman dan periksa sesi login/ukuran file.');
        const data=await response.json();
        if(!response.ok) throw new Error(response.status>=500 ? 'Impor belum berhasil. Data tidak disimpan. Periksa log server dan pastikan migrasi impor keuangan sudah dijalankan.' : (data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Permintaan gagal.'));
        return data;
    };
    document.getElementById('finance-import-open').addEventListener('click',()=>{
        if(busy)return;
        form.reset();token=null;preview.replaceChildren();message.textContent='';message.className='';
        document.getElementById('finance-import-year').value=document.getElementById('keuangan_tahun_table').value;
        update();bootstrap.Modal.getOrCreateInstance(modal).show();
    });
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;
        if(document.getElementById('finance-import-file').files[0]?.size>10*1024*1024){status('Ukuran file maksimal 10 MB.',true);return;}
        busy=true;form.inert=true;token=null;preview.replaceChildren();compare.disabled=true;update();status('Membaca dan membandingkan data...');
        try{const data=await send(form.dataset.preview,{method:'POST',body:new FormData(form)});token=data.token;preview.innerHTML=data.html;status('Periksa nilai yang dicentang. Data lama belum diubah.');}
        catch(error){status(error.message,true);}
        finally{busy=false;form.inert=false;compare.disabled=false;update();}
    });
    // Perubahan opsi/file memerlukan preview baru, agar pilihan tahun atau satuan tidak tertukar.
    form.addEventListener('change',()=>{token=null;preview.replaceChildren();update();});
    preview.addEventListener('change',event=>{
        if(event.target.id==='finance-import-all') preview.querySelectorAll('.finance-import-choice:not(:disabled)').forEach(input=>input.checked=event.target.checked);
        update();
    });
    modal.addEventListener('hide.bs.modal',event=>{if(busy)event.preventDefault();});
    save.addEventListener('click',async()=>{
        const choices=selected();if(busy || !token || !choices.length)return;
        if(!window.confirm(`Impor ${choices.length} nilai yang dipilih? Data lama pada indikator dan bulan tersebut akan diganti sesuai preview.`))return;
        busy=true;form.inert=true;compare.disabled=true;update();status('Menyimpan data pilihan...');
        try{
            const data=await send(form.dataset.commit,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({token,confirmed:true,selected:choices})});
            token=null;preview.replaceChildren();message.className='alert alert-success';message.textContent=data.message;
            document.getElementById('keuangan_tahun_table').value=data.year;onInitTable();
        }catch(error){status(error.message,true);}
        finally{busy=false;form.inert=false;compare.disabled=false;update();}
    });
})();
</script>
