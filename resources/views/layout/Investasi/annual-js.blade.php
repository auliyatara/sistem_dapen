<script>
(() => {
    const panel = document.getElementById('investasi-annual-panel');
    const month = document.getElementById('investment-month');
    month.value = String(new Date().getMonth() + 1);
    let records = [], year = 2026, category = 'Saham', loadMessage = '', spreadsheetRows = null, syncRequest = null;
    const sync = document.getElementById('investment-sync');
    const showSpreadsheet = result => {
        spreadsheetRows=result.rows; month.disabled=false;
        panel.querySelectorAll('[data-investment-category]').forEach(button => {
            button.hidden=!['Saham','Obligasi'].includes(button.dataset.investmentCategory);
        });
        if (!['Saham','Obligasi'].includes(category)) category='Saham';
        panel.querySelectorAll('[data-investment-category]').forEach(button => button.setAttribute('aria-selected',String(button.dataset.investmentCategory===category)));
        document.getElementById('investment-source-note').textContent='Sumber: Google Sheets · Sinkronisasi terakhir '+result.read_at+'. Hasil tersimpan untuk tahun '+year+'.';
        document.getElementById('investment-value-label').textContent='Nilai wajar dari spreadsheet';
        loadMessage=(result.warnings || []).join(' ') || `Data Sheets tahun ${year} (${result.rows.length} instrumen).`;
        paint();
    };
    window.loadSavedInvestmentAnnual = async selectedYear => {
        try {
            const response=await fetch(sync.dataset.url+'?year='+selectedYear,{headers:{Accept:'application/json'},cache:'no-store'});
            if (!response.ok) return false;
            const result=await response.json();
            if (selectedYear !== Number(document.getElementById('investasi_tahun_table').value)) return true;
            if (syncRequest) return true;
            if (!result.snapshot) return false;
            showSpreadsheet(result.snapshot);return true;
        } catch (error) { return false; }
    };
    const money = value => value === null ? 'Belum tercatat' : new Intl.NumberFormat('id-ID', {style:'currency',currency:'IDR',maximumFractionDigits:0}).format(value);
    const amount = value => value === null || value === undefined || value === '' || !Number.isFinite(Number(value)) ? null : Number(value);
    const kind = name => /sukuk|syariah.*obligasi|obligasi.*syariah/i.test(name) ? 'Sukuk' : /saham/i.test(name) ? 'Saham' : /obligasi/i.test(name) ? 'Obligasi' : 'Lainnya';
    const sum = values => {const present = values.filter(value => value !== null); return present.length ? present.reduce((a,b) => a+b,0) : null;};
    const selectedMonthValue = (list, prefix) => amount((list || []).find(row => Number(row[prefix+'_tahun']) === year && Number(row[prefix+'_bulan']) === Number(month.value))?.[prefix+'_nilai_wajar']);
    const spreadsheetMonthRow = row => {
        const cutoff=year+'-'+String(month.value).padStart(2,'0')+'-31';
        const history=(row.history || []).filter(item => item.date <= cutoff);
        const latest=history[history.length-1];
        if (!latest) return row.date && row.date <= cutoff ? {...row,value:null,note:'Riwayat belum tersedia; sinkronkan ulang untuk memeriksa nilai per bulan.'} : null;
        const fields=Object.fromEntries(latest.cells.map(cell => [cell.label,cell.value]));
        const number = value => {
            if (value === undefined || value === null || String(value).trim() === '' || String(value).trim() === '-') return null;
            let text=String(value).replace(/[^\d.,()\-]/g,'');
            const negative=text.includes('(');text=text.replace(/[()]/g,'');
            text=row.source_group === 'Saham' ? text.replace(/\./g,'').replace(',','.') : text.replace(/,/g,'');
            return text !== '' && Number.isFinite(Number(text)) ? Number(text)*(negative ? -1 : 1) : null;
        };
        const portfolio=row.group.toUpperCase() === 'PORTOFOLIO';
        const stock=row.source_group === 'Saham' && !portfolio;
        const result={...row,date:latest.date,history,
            cost:number(fields[stock ? 'NILAI PEROLEHAN' : portfolio ? 'HARGA PEROLEHAN' : 'Saldo Nilai Buku (Rp)']),
            value:portfolio ? null : number(fields[stock ? 'HARGA WAJAR' : 'Nilai Pasar (Rp)']),value_date:null};
        const marketDate=String(fields['Tanggal Harga Pasar'] || '').match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (stock) {
            result.value=null;
            result.note='Nilai wajar historis belum tersedia. Harga saat ini dari spreadsheet dapat dilihat di detail dan tidak masuk total nilai wajar bulanan.';
        } else if (!portfolio && !marketDate) {
            result.value=null;
            result.note='Tanggal harga pasar belum tersedia; nilai pasar tidak dianggap sebagai nilai wajar historis.';
        }
        if (marketDate) {
            result.value_date=marketDate[3]+'-'+marketDate[2].padStart(2,'0')+'-'+marketDate[1].padStart(2,'0');
            if (result.value_date > cutoff || Number(marketDate[3]) !== year) {result.value=null;result.value_date=null;}
        }
        return result;
    };
    const sheetColumnLabel = (label,row) => row.source_group === 'Saham' && row.group.toUpperCase() !== 'PORTOFOLIO' && /^(HARGA SAAT INI|HARGA WAJAR)$/i.test(label)
        ? label+' (terkini, bukan historis)' : label;
    const formatSheetCell = (cell, row) => {
        const value=String(cell.value || '').trim();
        if (!value) return '—';
        if (!/tanggal|jatuh\s*tempo/i.test(cell.label)) return value;
        const parts=value.match(/^(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})$/);
        if (!parts) return value;
        const american=row.source_group === 'Obligasi' && /^tanggal transaksi$/i.test(cell.label);
        const day=Number(parts[american ? 2 : 1]), monthNumber=Number(parts[american ? 1 : 2]);
        let dateYear=Number(parts[3]);if(dateYear<100) dateYear+=2000;
        const date=new Date(Date.UTC(dateYear,monthNumber-1,day));
        if(date.getUTCFullYear()!==dateYear || date.getUTCMonth()!==monthNumber-1 || date.getUTCDate()!==day) return value;
        return new Intl.DateTimeFormat('id-ID',{day:'numeric',month:'long',year:'numeric',timeZone:'UTC'}).format(date);
    };
    const showSheetDetail = row => {
        document.getElementById('investment-sheet-title').textContent=row.name;
        const history=row.history || [];
        document.getElementById('investment-sheet-description').textContent=`Kelompok ${row.source_group} / ${row.group} · ${year} · ${history.length} baris transaksi/data`;
        const fields=document.getElementById('investment-sheet-fields'); fields.replaceChildren();
        const latest=history.findLast(item => item.date === row.date) || history[history.length-1];
        (latest?.cells || []).forEach(cell => {
            const tr=fields.insertRow();
            const label=document.createElement('th');label.textContent=sheetColumnLabel(cell.label,row);label.style.width='35%';tr.append(label);
            tr.insertCell().textContent=formatSheetCell(cell,row);
        });
        const head=document.getElementById('investment-sheet-history-head');head.replaceChildren();
        const headings=document.createElement('tr');
        ['Baris',...(latest?.cells || []).map(cell => sheetColumnLabel(cell.label,row))].forEach(label => {
            const th=document.createElement('th');th.textContent=label;th.style.whiteSpace='nowrap';headings.append(th);
        });head.append(headings);
        const body=document.getElementById('investment-sheet-history');body.replaceChildren();
        history.forEach(item => {
            const tr=body.insertRow();
            [item.line,...item.cells.map(cell => formatSheetCell(cell,row))].forEach(value => {const td=tr.insertCell();td.textContent=value;td.style.whiteSpace='nowrap';});
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('investment-sheet-detail')).show();
    };
    const paint = () => {
        document.getElementById('investment-year-label').textContent = year;
        panel.querySelectorAll('thead th')[2].textContent = spreadsheetRows === null ? 'Tanggal perolehan' : 'Transaksi terakhir';
        panel.querySelector('p.fs-7').textContent = spreadsheetRows === null
            ? 'Nilai wajar dijumlahkan dari rincian bila tersedia; nilai rekap induk tidak dihitung dua kali. Ringkasan mengikuti pencarian dan bulan pilihan.'
            : 'Posisi mengikuti transaksi terakhir sampai akhir bulan pilihan pada tahun ini. Saham (link pertama) dan Obligasi (link kedua) dihitung terpisah. Harga pasar mengikuti catatan spreadsheet; harga historis yang tidak tersedia tidak diperkirakan.';
        const term = document.getElementById('investment-search').value.trim().toLocaleLowerCase('id-ID');
        const parents = records.filter(parent => {
            const own = parent.investasi_nilai_wajar || [];
            return own.some(row => Number(row.investasi_bulan_tahun) === year)
                || (parent.investasi_subdata || []).some(child => (child.investasi_subdata_nilai_wajar || []).some(row => Number(row.investasi_subdata_bulan_tahun) === year))
                || String(parent.investasi_tanggal_nilai_perolehan || '').startsWith(year+'-');
        });
        const rows = [];
        parents.forEach(parent => {
            const children = parent.investasi_subdata || [];
            const parentKind = kind(parent.investasi_jenis || '');
            if (children.length) {
                children.forEach(child => {
                    const childKind = kind(child.investasi_subdata_nama || '');
                    rows.push({name:child.investasi_subdata_nama || 'Tanpa nama',group:parent.investasi_jenis,kind:childKind === 'Lainnya' ? parentKind : childKind,cost:null,date:null,value:selectedMonthValue(child.investasi_subdata_nilai_wajar,'investasi_subdata_bulan'),id:child.investasi_subdata_id,child:true,note:'Rincian investasi; nilai perolehan belum tersedia per instrumen.'});
                });
            } else rows.push({name:parent.investasi_jenis,group:'',kind:parentKind,cost:amount(parent.investasi_nilai_perolehan),date:parent.investasi_tanggal_nilai_perolehan,value:selectedMonthValue(parent.investasi_nilai_wajar,'investasi_bulan'),id:parent.investasi_id,child:false,note:parent.investasi_hasil_pemantauan || ''});
        });
        const visible = (spreadsheetRows === null ? rows : spreadsheetRows.map(spreadsheetMonthRow).filter(Boolean)).filter(row => (spreadsheetRows === null ? row.kind : row.source_group) === category && (row.name+' '+row.group+' '+row.kind).toLocaleLowerCase('id-ID').includes(term));
        document.getElementById('investment-count').textContent = visible.length;
        document.getElementById('investment-cost').textContent = money(sum(visible.map(row => row.cost)));
        document.getElementById('investment-value').textContent = money(sum(visible.map(row => row.value)));
        if (visible.some(row => row.value === null) && visible.some(row => row.value !== null)) document.getElementById('investment-value').textContent+=' (sebagian)';
        document.getElementById('investment-load-status').textContent = loadMessage || (visible.length ? `${visible.length} instrumen ${category.toLowerCase()} · ${year}` : `Belum ada data ${category.toLowerCase()} tahun ${year}.`);
        const body = document.getElementById('investment-annual-rows'); body.replaceChildren();
        visible.forEach(row => {
            const tr = body.insertRow();
            let date = 'Belum tercatat';
            if (/^\d{4}-\d{2}-\d{2}/.test(row.date || '')) date = new Intl.DateTimeFormat('id-ID',{day:'numeric',month:'long',year:'numeric',timeZone:'UTC'}).format(new Date(row.date.slice(0,10)+'T00:00:00Z'));
            const nameCell=tr.insertCell();
            const nameButton=document.createElement('button');nameButton.type='button';nameButton.className='btn btn-link p-0 text-start fw-bold';nameButton.textContent=row.name;
            nameButton.addEventListener('click', () => spreadsheetRows !== null ? showSheetDetail(row) : (row.child ? onDetailSubdata(row.id) : onDetail(row.id)));
            nameCell.append(nameButton);
            if (row.group) {const group=document.createElement('div');group.className='text-muted fs-7 mt-1';group.textContent=row.group;nameCell.append(group);}
            for (const value of [row.kind,date,money(row.cost),money(row.value),row.note+(row.value_date ? ' Tanggal harga pasar: '+row.value_date : '')]) tr.insertCell().textContent = value;
            if (spreadsheetRows !== null) {tr.insertCell().textContent = 'Kelompok '+row.source_group+' / '+row.group; return;}
            const button = document.createElement('button'); button.type='button'; button.className='btn btn-sm btn-light-primary'; button.textContent='Detail';
            button.addEventListener('click', () => row.child ? onDetailSubdata(row.id) : onDetail(row.id));
            tr.insertCell().append(button);
        });
        if (!visible.length) {const cell=body.insertRow().insertCell();cell.colSpan=7;cell.className='text-center text-muted py-8';cell.textContent=loadMessage || `Belum ada data untuk ${year}. Data tahun lain tidak ditampilkan pada tahun ini.`;}
    };
    window.renderInvestmentAnnual = (data, selectedYear, message = '') => {
        if (syncRequest) syncRequest.abort();
        syncRequest = null; sync.disabled=false; sync.textContent='Sinkronkan dengan Spreadsheet';
        spreadsheetRows=null; month.disabled=false;
        panel.querySelectorAll('[data-investment-category]').forEach(button => {button.hidden=false;});
        document.getElementById('investment-source-note').textContent='Data SIDIG sesuai tahun pilihan. Nilai kosong berarti belum tercatat.';
        document.getElementById('investment-value-label').textContent='Nilai wajar bulan terpilih';
        records=data;year=selectedYear;loadMessage=message;paint();
    };
    sync.addEventListener('click', async () => {
        if (syncRequest) return;
        const controller = new AbortController(), requestedYear = year;
        syncRequest=controller; sync.disabled=true; sync.textContent='Membaca Spreadsheet...';
        loadMessage='Sedang membaca data terbaru dari Google Sheets...';paint();
        const timeout=setTimeout(() => controller.abort(),95000);
        try {
            const response=await fetch(sync.dataset.url,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({year:requestedYear}),signal:controller.signal});
            if (!(response.headers.get('content-type') || '').includes('application/json')) throw new Error('Sesi atau server tidak memberikan data. Muat ulang halaman lalu coba kembali.');
            const result=await response.json();
            if (!response.ok) throw new Error(result.message || 'Spreadsheet gagal dibaca.');
            if (requestedYear !== year || syncRequest !== controller) return;
            showSpreadsheet(result);
        } catch (error) {
            if (syncRequest === controller) {loadMessage=error.name === 'AbortError' ? 'Pembacaan terlalu lama. Silakan coba sinkronkan kembali.' : error.message;paint();}
        } finally {
            clearTimeout(timeout);
            if (syncRequest === controller) {syncRequest=null;sync.disabled=false;sync.textContent='Sinkronkan dengan Spreadsheet';}
        }
    });
    panel.querySelectorAll('[data-investment-category]').forEach(button => button.addEventListener('click', () => {
        category=button.dataset.investmentCategory;
        panel.querySelectorAll('[data-investment-category]').forEach(item => item.setAttribute('aria-selected', String(item===button)));
        paint();
    }));
    document.getElementById('investment-search').addEventListener('input',paint);
    month.addEventListener('change',paint);
})();
</script>
