(function(){
 'use strict';
 if (!window.wc || !window.wc.wcBlocksRegistry || !window.wc.wcSettings || !window.wp || !window.wp.element) return;
 var el=window.wp.element.createElement;
 var useState=window.wp.element.useState;
 var useEffect=window.wp.element.useEffect;
 var useRef=window.wp.element.useRef;
 var settings=window.wc.wcSettings.getSetting('ccip_bank_data', {});
 var en=settings.lang==='en';
 function tr(fa,english){return en?english:fa;}
 var cards=settings.cards||[];
 function CheckoutPayment(props){
   var card=cards[0]||{};
   var phoneState=useState(''), phone=phoneState[0],setPhone=phoneState[1];
   var receiptState=useState(''),receipt=receiptState[0],setReceipt=receiptState[1];
   var messageState=useState(''),message=messageState[0],setMessage=messageState[1];
   var uploadingState=useState(false),uploading=uploadingState[0],setUploading=uploadingState[1];
   var copyState=useState(''),copyMessage=copyState[0],setCopyMessage=copyState[1];
   var latest=useRef({phone:'',receipt:'',uploading:false});
   latest.current={phone:phone,receipt:receipt,uploading:uploading};
   var registration=props.eventRegistration || {};
   var responseTypes=props.emitResponse && props.emitResponse.responseTypes || {SUCCESS:'success',ERROR:'error'};
   useEffect(function(){
     if(!registration.onPaymentSetup) return;
     return registration.onPaymentSetup(function(){
       var v=latest.current;
       var normalized=String(v.phone).replace(/[۰-۹]/g,function(n){return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(n));}).replace(/[^0-9+]/g,'');
       if(!/^(09\d{9}|\+989\d{9}|989\d{9})$/.test(normalized)){
         return {type:responseTypes.ERROR,message:tr('شماره موبایل معتبر وارد کنید.','Please enter a valid Iranian mobile number.')};
       }
       if(v.uploading || !v.receipt){
         return {type:responseTypes.ERROR,message:tr('ابتدا فیش را بارگذاری کنید و منتظر تکمیل آن بمانید.','Upload the receipt and wait for it to complete.')};
       }
       return {type:responseTypes.SUCCESS, meta:{paymentMethodData:{ccip_card:'0',ccip_phone:normalized,ccip_receipt_token:v.receipt}}};
     });
   },[registration.onPaymentSetup,responseTypes.SUCCESS,responseTypes.ERROR]);
   function upload(event){
     var file=event.target.files && event.target.files[0];
     setReceipt('');
     if(!file)return;
     if(file.size>5*1024*1024){setMessage(tr('فایل نباید بیشتر از ۵ مگابایت باشد.','File must be 5 MB or smaller.'));return;}
     setUploading(true);setMessage(tr('در حال بارگذاری فیش...','Uploading receipt...'));
     var form=new FormData();
     form.append('action','ccip_upload_receipt');form.append('nonce',settings.nonce);form.append('receipt',file);
     fetch(settings.ajax,{method:'POST',body:form,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(result){
       if(result && result.success && result.data && result.data.token){setReceipt(result.data.token);setMessage(tr('✓ فیش بارگذاری شد.','✓ Receipt uploaded.'));}
       else {setMessage(result&&result.data&&result.data.message || tr('بارگذاری فیش ناموفق بود.','Receipt upload failed.'));}
     }).catch(function(){setMessage(tr('خطای ارتباط با سرور هنگام بارگذاری.','Server connection error during upload.'));})
       .finally(function(){setUploading(false);});
   }
   function copyValue(value,event){
     if(event){event.preventDefault();event.stopPropagation();}
     var clean=String(value||'').replace(/\s+/g,'');
     if(!clean) return;
     function fallback(){
       var node=document.createElement('textarea');node.value=clean;
       node.style.position='fixed';node.style.opacity='0';document.body.appendChild(node);node.select();
       var result=false;try{result=document.execCommand('copy');}catch(e){}node.remove();return result;
     }
     var write=(navigator.clipboard&&window.isSecureContext)?navigator.clipboard.writeText(clean).then(function(){return true;}).catch(fallback):Promise.resolve(fallback());
     write.then(function(ok){setCopyMessage(ok?tr('کپی شد ✓','Copied ✓'):tr('کپی ناموفق بود','Copy failed'));});
   }
   var digits=String(card.number||'').replace(/\D/g,'').replace(/(.{4})(?=.)/g,'$1 ');
   return el('div',{id:'ccip-app',className:'ccip-block-form',dir:en?'ltr':'rtl'},
     settings.description?el('p',null,settings.description):null,
     el('div',{className:'ccip-cards'},el('div',{className:'ccip-card ccip-bank-'+(card.slug||'custom')},
       el('div',{className:'ccip-card-face ccip-click-copy',role:'button',tabIndex:0, title:tr('برای کپی شماره کارت کلیک کنید','Click to copy card number'),onClick:function(e){copyValue(card.number,e);},onKeyDown:function(e){if(e.key==='Enter'||e.key===' '){copyValue(card.number,e);}},style:card.image?{backgroundImage:'url("'+card.image+'")',backgroundSize:'100% 100%'}:{}},
         el('div',{className:'ccip-card-number',dir:'ltr'},digits),
         card.iban?el('div',{className:'ccip-card-iban ccip-click-iban',role:'button',tabIndex:0,title:tr('برای کپی شبا کلیک کنید','Click to copy IBAN'),onClick:function(e){copyValue(card.iban,e);},onKeyDown:function(e){if(e.key==='Enter'||e.key===' '){copyValue(card.iban,e);}}},el('small',null,tr('شبا','IBAN')),el('b',{dir:'ltr'},card.iban)):null,
         el('div',{className:'ccip-card-footer'},el('span',{className:'ccip-card-holder'},card.holder))
       )
     )),
     el('p',{className:'ccip-copy-feedback',role:'status','aria-live':'polite'},copyMessage),
     el('div',{className:'ccip-form-grid'},
       el('div',{className:'ccip-control'},
         el('label',{htmlFor:'ccip-block-receipt'},tr('آپلود تصویر فیش واریز یا PDF *','Upload receipt image or PDF *')),
         el('input',{id:'ccip-block-receipt',type:'file',accept:'.jpg,.jpeg,.png,.webp,.pdf',onChange:upload,disabled:uploading}),
         el('small',{role:'status'},message)
       ),
       el('div',{className:'ccip-control'},
         el('label',{htmlFor:'ccip-block-phone'},tr('شماره موبایل واریزکننده *','Sender mobile number *')),
         el('input',{id:'ccip-block-phone',type:'tel',inputMode:'tel',autoComplete:'tel',placeholder:'09123456789',value:phone,onChange:function(e){setPhone(e.target.value);}}),
         el('small',null,tr('این شماره همراه سفارش ثبت می‌شود.','This number is saved with the order.'))
       )
     ),
     el('p',{className:'ccip-disclaimer'},tr('فیش واریز باید توسط مدیر بررسی شود.','The transfer receipt must be reviewed by the store administrator.'))
   );
 }
 window.wc.wcBlocksRegistry.registerPaymentMethod({
   name:'ccip_bank',
   label:window.wp.htmlEntities?window.wp.htmlEntities.decodeEntities(settings.title||'Bank transfer'):settings.title||'Bank transfer',
   content:el(CheckoutPayment),
   edit:el('div',null,settings.title||'Bank transfer'),
   canMakePayment:function(){return cards.length>0;},
   ariaLabel:settings.title||'Bank transfer',
   supports:{features:settings.supports||['products']}
 });
})();
