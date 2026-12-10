@extends('layouts.admin')
@section('title','My Profile | ElevateHer360 Administration')

@section('content')
<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow">Account</span>
        <h1>My Profile</h1>
        <p>Manage your account details, signature, notification preferences and password.</p>
    </div>
</div>

<style>
.eh-profile-tabs{display:flex;gap:8px;margin-bottom:18px;padding:6px;width:fit-content;max-width:100%;background:#f5f5f6;border:1px solid #e7e7e9;border-radius:12px;overflow-x:auto}
.eh-profile-tab{appearance:none;border:0;border-radius:9px;background:transparent;color:#5d626a;padding:10px 16px;font:inherit;font-weight:700;white-space:nowrap;cursor:pointer}
.eh-profile-tab.active{background:#800000;color:#fff;box-shadow:0 2px 8px rgba(128,0,0,.16)}
[data-profile-panel][hidden]{display:none!important}
.eh-sig-current{display:flex;align-items:center;gap:18px;flex-wrap:wrap;padding:14px 16px;margin-bottom:18px;border:1px solid #e4e7ec;border-radius:12px;background:#fcfcfd}
.eh-sig-current img{max-height:80px;max-width:280px;object-fit:contain;background:repeating-conic-gradient(#f2f4f7 0 25%,#fff 0 50%) 0 0/14px 14px;border-radius:8px;padding:6px}
.eh-sig-current form{margin:0}
.eh-sig-modes{display:flex;gap:6px;margin-bottom:12px}
.eh-sig-mode{appearance:none;border:1px solid #d0d5dd;border-radius:999px;background:#fff;padding:7px 14px;font:inherit;font-weight:600;color:#344054;cursor:pointer}
.eh-sig-mode.active{border-color:#800000;background:#800000;color:#fff}
.eh-sig-box{border:1.5px dashed #d0d5dd;border-radius:12px;background:#fff;min-height:170px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}
.eh-sig-box canvas.eh-sig-draw{width:100%;max-width:600px;height:200px;touch-action:none;cursor:crosshair}
.eh-sig-drop{display:flex;flex-direction:column;align-items:center;gap:8px;padding:24px;text-align:center;color:#475467;cursor:pointer;width:100%}
.eh-sig-drop i{font-size:1.8rem;color:#800000}
.eh-sig-drop.dragging{background:#fff5f5}
.eh-sig-preview{display:flex;flex-direction:column;gap:10px;margin-top:14px}
.eh-sig-preview img{max-height:110px;max-width:100%;align-self:flex-start;object-fit:contain;background:repeating-conic-gradient(#f2f4f7 0 25%,#fff 0 50%) 0 0/14px 14px;border-radius:8px;padding:8px;border:1px solid #e4e7ec}
.eh-sig-tools{display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-top:10px;font-size:.9rem}
.eh-sig-tools label{display:inline-flex;align-items:center;gap:10px;margin:0;font-weight:600}
.eh-sig-tools input[type=range]{width:160px;margin:0}
.eh-sig-error{color:#b42318;font-weight:600;margin:8px 0 0}
.eh-profile-password-wrap{position:relative}
.eh-profile-password-wrap input{width:100%;padding-right:46px}
.eh-profile-password-toggle{position:absolute;right:7px;top:50%;transform:translateY(-50%);width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:8px;background:transparent;color:#62666d;cursor:pointer}
.eh-profile-password-toggle:hover,.eh-profile-password-toggle:focus-visible{color:#800000;background:rgba(128,0,0,.07);outline:none}
</style>

<div class="eh-profile-tabs" role="tablist" aria-label="Profile sections">
    <button type="button" class="eh-profile-tab active" id="profileDetailsTab" role="tab" aria-selected="true" aria-controls="profileDetailsPanel" data-profile-tab="details">
        <i class="fas fa-user"></i> Profile Details
    </button>
    <button type="button" class="eh-profile-tab" id="profileSignatureTab" role="tab" aria-selected="false" aria-controls="profileSignaturePanel" data-profile-tab="signature">
        <i class="fas fa-signature"></i> My Signature
    </button>
    <button type="button" class="eh-profile-tab" id="profilePasswordTab" role="tab" aria-selected="false" aria-controls="profilePasswordPanel" data-profile-tab="password">
        <i class="fas fa-key"></i> Change Password
    </button>
    <button type="button" class="eh-profile-tab" id="profileNotificationsTab" role="tab" aria-selected="false" aria-controls="profileNotificationsPanel" data-profile-tab="notifications">
        <i class="fas fa-bell"></i> Notifications
    </button>
</div>

<section class="admin-panel" id="profileDetailsPanel" role="tabpanel" aria-labelledby="profileDetailsTab" data-profile-panel="details">
    <div class="admin-panel-head">
        <div><h2>Profile Details</h2><p>Update the name and email attached to your account.</p></div>
    </div>

    <form method="POST" action="{{ route('admin.profile.update') }}" data-profile-form="details">
        @csrf
        @method('PUT')
        <div class="modal-grid">
            <div class="form-group">
                <label for="profileName">Full Name *</label>
                <input id="profileName" name="name" value="{{ old('name',$user->name) }}" required placeholder="Enter your full name">
            </div>
            <div class="form-group">
                <label for="profileEmail">Email Address *</label>
                <input id="profileEmail" type="email" name="email" value="{{ old('email',$user->email) }}" required placeholder="name@example.com">
            </div>
        </div>
        <div class="eh-form-actions">
            <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Profile</button>
        </div>
    </form>
</section>

<section class="admin-panel" id="profileSignaturePanel" role="tabpanel" aria-labelledby="profileSignatureTab" data-profile-panel="signature" hidden>
    <div class="admin-panel-head">
        <div><h2>My Signature</h2><p>Save your signature once. It is placed for you when it's your turn to sign in E-Signatures, and on event certificates you choose to sign. You can still move it before you finish.</p></div>
    </div>

    @if($savedSignature)
        <div class="eh-sig-current">
            <img src="{{ $savedSignature }}" alt="Your saved signature">
            <div>
                <strong>Your saved signature</strong>
                <p style="margin:4px 0 8px;color:#667085">Upload or draw a new one below to replace it.</p>
                <form method="POST" action="{{ route('admin.profile.signature.destroy') }}" data-profile-form="signature">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-outline btn-sm" type="submit"><i class="fas fa-trash"></i> Remove signature</button>
                </form>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.profile.signature') }}" data-profile-form="signature" data-sig-form>
        @csrf
        @method('PUT')
        <input type="hidden" name="signature" data-sig-value>

        <div class="eh-sig-modes" role="tablist" aria-label="How to add your signature">
            <button type="button" class="eh-sig-mode active" data-sig-mode="upload" role="tab" aria-selected="true"><i class="fas fa-upload"></i> Upload a photo or scan</button>
            <button type="button" class="eh-sig-mode" data-sig-mode="draw" role="tab" aria-selected="false"><i class="fas fa-pen"></i> Draw it</button>
        </div>

        <div data-sig-panel="upload">
            <div class="eh-sig-box">
                <label class="eh-sig-drop" data-sig-drop>
                    <i class="fas fa-image" aria-hidden="true"></i>
                    <strong>Choose an image of your signature</strong>
                    <span>Sign on plain white paper with a dark pen, then take a clear photo or scan. PNG or JPG, up to 5 MB. The paper background is removed for you.</span>
                    <input type="file" accept="image/png,image/jpeg,image/webp" data-sig-file style="position:absolute;width:1px;height:1px;opacity:0">
                </label>
            </div>
            <div class="eh-sig-tools" data-sig-clean-tools hidden>
                <label>Remove background <input type="range" min="120" max="245" value="200" data-sig-threshold></label>
                <span style="color:#667085">Move right if paper still shows, left if the ink looks faint.</span>
            </div>
        </div>

        <div data-sig-panel="draw" hidden>
            <div class="eh-sig-box"><canvas class="eh-sig-draw" width="600" height="200" data-sig-draw aria-label="Draw your signature here"></canvas></div>
            <div class="eh-sig-tools"><button type="button" class="btn-link" data-sig-clear><i class="fas fa-eraser"></i> Clear</button></div>
        </div>

        <div class="eh-sig-preview" data-sig-preview hidden>
            <strong>How it will look on documents</strong>
            <img alt="Preview of your signature" data-sig-preview-img>
        </div>

        <label class="permission-check" style="margin-top:14px">
            <input type="checkbox" name="confirm" value="1" required>
            <span>This is my own signature, and I agree that it is applied as my electronic signature when I sign documents in ElevateHer360.</span>
        </label>
        <p class="eh-sig-error" data-sig-error hidden></p>

        <div class="eh-form-actions">
            <button class="btn btn-primary" data-sig-save disabled><i class="fas fa-floppy-disk"></i> Save Signature</button>
        </div>
    </form>
</section>

<section class="admin-panel" id="profileNotificationsPanel" role="tabpanel" aria-labelledby="profileNotificationsTab" data-profile-panel="notifications" hidden>
    <div class="admin-panel-head">
        <div><h2>Notification Preferences</h2><p>Choose which updates you want to receive in-app and by email.</p></div>
    </div>

    @php
        $notificationCategories = array_keys(\App\Support\NotificationPreferences::CATEGORIES);
        $disabledNotifications = (array) ($user->notification_preferences['disabled'] ?? []);
        $enabledNotifications = old('notifications', array_values(array_diff($notificationCategories, $disabledNotifications)));
    @endphp
    <form method="POST" action="{{ route('admin.profile.notifications') }}" data-profile-form="notifications">
        @csrf
        @method('PUT')
        <div class="modal-grid">
            <div class="form-group full">
                @foreach(\App\Support\NotificationPreferences::labels() as $key => $label)
                    <label class="permission-check" style="margin-bottom:10px">
                        <input type="checkbox" name="notifications[]" value="{{ $key }}" @checked(in_array($key, (array) $enabledNotifications, true))>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div class="eh-form-actions">
            <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Notification Preferences</button>
        </div>
    </form>
</section>

<section class="admin-panel" id="profilePasswordPanel" role="tabpanel" aria-labelledby="profilePasswordTab" data-profile-panel="password" hidden>
    <div class="admin-panel-head">
        <div><h2>Change Password</h2><p>Confirm your current password before setting a new one.</p></div>
    </div>

    <form method="POST" action="{{ route('admin.profile.password') }}" data-profile-form="password">
        @csrf
        @method('PUT')
        <div class="modal-grid">
            <div class="form-group full">
                <label for="currentPassword">Current Password *</label>
                <div class="eh-profile-password-wrap">
                    <input id="currentPassword" type="password" name="current_password" required autocomplete="current-password" placeholder="Enter current password">
                    <button type="button" class="eh-profile-password-toggle" data-password-toggle="currentPassword" aria-label="Show current password" aria-pressed="false"><i class="fas fa-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <div class="form-group">
                <label for="newPassword">New Password *</label>
                <div class="eh-profile-password-wrap">
                    <input id="newPassword" type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Minimum 8 characters">
                    <button type="button" class="eh-profile-password-toggle" data-password-toggle="newPassword" aria-label="Show new password" aria-pressed="false"><i class="fas fa-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <div class="form-group">
                <label for="confirmPassword">Confirm New Password *</label>
                <div class="eh-profile-password-wrap">
                    <input id="confirmPassword" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" placeholder="Repeat new password">
                    <button type="button" class="eh-profile-password-toggle" data-password-toggle="confirmPassword" aria-label="Show confirmed password" aria-pressed="false"><i class="fas fa-eye" aria-hidden="true"></i></button>
                </div>
            </div>
        </div>
        <div class="eh-form-actions">
            <button class="btn btn-primary"><i class="fas fa-key"></i> Change Password</button>
        </div>
    </form>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const tabs=[...document.querySelectorAll('[data-profile-tab]')];
    const panels=[...document.querySelectorAll('[data-profile-panel]')];
    const activate=(name)=>{
        const active=tabs.some((tab)=>tab.dataset.profileTab===name)?name:'details';
        tabs.forEach((tab)=>{
            const selected=tab.dataset.profileTab===active;
            tab.classList.toggle('active',selected);
            tab.setAttribute('aria-selected',selected?'true':'false');
        });
        panels.forEach((panel)=>panel.hidden=panel.dataset.profilePanel!==active);
    };
    activate(location.hash === '#signature' ? 'signature' : sessionStorage.getItem('ehAdminProfileTab'));
    tabs.forEach((tab)=>tab.addEventListener('click',()=>{
        sessionStorage.setItem('ehAdminProfileTab',tab.dataset.profileTab);
        activate(tab.dataset.profileTab);
    }));
    document.querySelectorAll('[data-profile-form]').forEach((form)=>form.addEventListener('submit',()=>{
        sessionStorage.setItem('ehAdminProfileTab',form.dataset.profileForm);
    }));
    document.querySelectorAll('[data-password-toggle]').forEach((button)=>button.addEventListener('click',()=>{
        const input=document.getElementById(button.dataset.passwordToggle);
        if(!input)return;
        const show=input.type==='password';
        input.type=show?'text':'password';
        const icon=button.querySelector('i');
        icon?.classList.toggle('fa-eye',!show);
        icon?.classList.toggle('fa-eye-slash',show);
        button.setAttribute('aria-pressed',show?'true':'false');
    }));

    /* ---------- My Signature: upload (background removed) or draw ---------- */
    const sigForm=document.querySelector('[data-sig-form]');
    if(sigForm){
        const value=sigForm.querySelector('[data-sig-value]');
        const save=sigForm.querySelector('[data-sig-save]');
        const preview=sigForm.querySelector('[data-sig-preview]');
        const previewImg=sigForm.querySelector('[data-sig-preview-img]');
        const errorEl=sigForm.querySelector('[data-sig-error]');
        const fileInput=sigForm.querySelector('[data-sig-file]');
        const drop=sigForm.querySelector('[data-sig-drop]');
        const threshold=sigForm.querySelector('[data-sig-threshold]');
        const cleanTools=sigForm.querySelector('[data-sig-clean-tools]');
        const drawCanvas=sigForm.querySelector('[data-sig-draw]');
        let mode='upload', sourceImage=null, drawn=false;

        const showError=(text)=>{errorEl.textContent=text||'';errorEl.hidden=!text;};
        const setResult=(url)=>{
            value.value=url||'';
            save.disabled=!url;
            preview.hidden=!url;
            if(url)previewImg.src=url;
        };

        // Crop a canvas to its ink (non-transparent pixels), scaled down to at most 1200px wide.
        const cropToInk=(canvas)=>{
            const ctx=canvas.getContext('2d');
            const {width,height}=canvas;
            const data=ctx.getImageData(0,0,width,height).data;
            let minX=width,minY=height,maxX=-1,maxY=-1;
            for(let y=0;y<height;y++)for(let x=0;x<width;x++){
                if(data[(y*width+x)*4+3]>20){if(x<minX)minX=x;if(x>maxX)maxX=x;if(y<minY)minY=y;if(y>maxY)maxY=y;}
            }
            if(maxX<0)return null;
            const pad=8;
            minX=Math.max(0,minX-pad);minY=Math.max(0,minY-pad);maxX=Math.min(width-1,maxX+pad);maxY=Math.min(height-1,maxY+pad);
            const w=maxX-minX+1,h=maxY-minY+1,scale=Math.min(1,1200/w,600/h);
            const out=document.createElement('canvas');
            out.width=Math.max(40,Math.round(w*scale));out.height=Math.max(20,Math.round(h*scale));
            out.getContext('2d').drawImage(canvas,minX,minY,w,h,0,0,out.width,out.height);
            return out.toDataURL('image/png');
        };

        // Turn light paper transparent and keep the ink, with soft edges.
        const cleanUpload=()=>{
            if(!sourceImage)return;
            const scale=Math.min(1,1600/sourceImage.naturalWidth,1000/sourceImage.naturalHeight);
            const canvas=document.createElement('canvas');
            canvas.width=Math.max(1,Math.round(sourceImage.naturalWidth*scale));
            canvas.height=Math.max(1,Math.round(sourceImage.naturalHeight*scale));
            const ctx=canvas.getContext('2d',{willReadFrequently:true});
            ctx.drawImage(sourceImage,0,0,canvas.width,canvas.height);
            const img=ctx.getImageData(0,0,canvas.width,canvas.height);
            const d=img.data,cut=Number(threshold.value),soft=25;
            for(let i=0;i<d.length;i+=4){
                const lum=0.299*d[i]+0.587*d[i+1]+0.114*d[i+2];
                const alpha=lum>=cut?0:(lum<=cut-soft?255:Math.round(255*(cut-lum)/soft));
                d[i+3]=Math.min(d[i+3],alpha);
            }
            ctx.putImageData(img,0,0);
            const url=cropToInk(canvas);
            if(!url){setResult(null);showError('No signature was found in that image. Try a clearer photo, or move the slider right.');return;}
            showError('');
            setResult(url);
        };

        const loadFile=(file)=>{
            if(!file)return;
            if(!/^image\/(png|jpeg|webp)$/.test(file.type)){showError('Choose a PNG or JPG image.');return;}
            if(file.size>5*1024*1024){showError('That image is larger than 5 MB.');return;}
            const reader=new FileReader();
            reader.onload=()=>{
                const img=new Image();
                img.onload=()=>{sourceImage=img;cleanTools.hidden=false;cleanUpload();};
                img.onerror=()=>showError('That image could not be opened.');
                img.src=reader.result;
            };
            reader.readAsDataURL(file);
        };
        fileInput.addEventListener('change',()=>loadFile(fileInput.files[0]));
        threshold.addEventListener('input',cleanUpload);
        ['dragenter','dragover'].forEach((t)=>drop.addEventListener(t,(e)=>{e.preventDefault();drop.classList.add('dragging');}));
        ['dragleave','drop'].forEach((t)=>drop.addEventListener(t,(e)=>{e.preventDefault();drop.classList.remove('dragging');}));
        drop.addEventListener('drop',(e)=>loadFile(e.dataTransfer?.files?.[0]));

        // Drawing
        const dctx=drawCanvas.getContext('2d');
        dctx.lineWidth=3.2;dctx.lineCap='round';dctx.lineJoin='round';dctx.strokeStyle='#0b1f4d';dctx.fillStyle='#0b1f4d';
        let last=null;
        const point=(e)=>{const r=drawCanvas.getBoundingClientRect();return{x:(e.clientX-r.left)*(drawCanvas.width/r.width),y:(e.clientY-r.top)*(drawCanvas.height/r.height)};};
        drawCanvas.addEventListener('pointerdown',(e)=>{drawCanvas.setPointerCapture(e.pointerId);last=point(e);dctx.beginPath();dctx.arc(last.x,last.y,1.4,0,Math.PI*2);dctx.fill();drawn=true;});
        drawCanvas.addEventListener('pointermove',(e)=>{if(!last)return;const p=point(e);dctx.beginPath();dctx.moveTo(last.x,last.y);dctx.quadraticCurveTo(last.x,last.y,(last.x+p.x)/2,(last.y+p.y)/2);dctx.lineTo(p.x,p.y);dctx.stroke();last=p;});
        const endStroke=()=>{if(!last)return;last=null;setResult(drawn?cropToInk(drawCanvas):null);};
        drawCanvas.addEventListener('pointerup',endStroke);
        drawCanvas.addEventListener('pointercancel',endStroke);
        sigForm.querySelector('[data-sig-clear]').addEventListener('click',()=>{dctx.clearRect(0,0,drawCanvas.width,drawCanvas.height);drawn=false;setResult(null);});

        sigForm.querySelectorAll('[data-sig-mode]').forEach((btn)=>btn.addEventListener('click',()=>{
            mode=btn.dataset.sigMode;
            sigForm.querySelectorAll('[data-sig-mode]').forEach((b)=>{b.classList.toggle('active',b===btn);b.setAttribute('aria-selected',b===btn?'true':'false');});
            sigForm.querySelectorAll('[data-sig-panel]').forEach((p)=>p.hidden=p.dataset.sigPanel!==mode);
            showError('');
            if(mode==='draw')setResult(drawn?cropToInk(drawCanvas):null);else if(sourceImage)cleanUpload();else setResult(null);
        }));

        sigForm.addEventListener('submit',(e)=>{if(!value.value){e.preventDefault();showError('Upload or draw your signature first.');}});
    }
});
</script>
@endpush
