(function($){'use strict';
  function msg(key,fallback){return (window.CCIP&&CCIP.messages&&CCIP.messages[key])||fallback;}
  var state={card:'',phone:'',receipt:'',receiptName:'',verified:false,autoSubmitted:false};
  function app(){return $('#ccip-app');}
  function notice(el,msg,ok){el.text(msg).css('color',ok?'#138354':'#c33737');}
  function setBusy(btn,b){btn.prop('disabled',b);}
  function copyText(value){
    if(!value){return Promise.resolve(false);} 
    function backup(){var t=$('<textarea>').val(value).appendTo('body');t[0].select();try{document.execCommand('copy');t.remove();return true;}catch(e){t.remove();return false;}}
    if(navigator.clipboard && window.isSecureContext){
      return navigator.clipboard.writeText(value).then(function(){return true;}).catch(function(){return backup();});
    }
    return Promise.resolve(backup());
  }
  function updateCard(){
    var a=app();
    a.find('.ccip-card').removeClass('selected');
    var chosen=a.find('input[name="ccip_card"]:checked');
    chosen.closest('.ccip-card').addClass('selected');
  }
  function updateVerificationUI(){
    var wrap=$('#ccip-code-wrap');
    if(!CCIP.otpEnabled || !wrap.length) return;
    if(state.verified){wrap.addClass('is-verified').removeClass('is-hidden');}
  }
  function restore(){
    var a=app();if(!a.length)return;
    if(state.card!=='')a.find('input[name="ccip_card"][value="'+state.card+'"]').prop('checked',true);
    if(!a.find('input[name="ccip_card"]:checked').length){var first=a.find('input[name="ccip_card"]').first();first.prop('checked',true);state.card=first.val() || '';}
    a.find('#ccip-phone').val(state.phone);
    a.find('#ccip_receipt_token').val(state.receipt);
    if(state.receiptName)notice(a.find('#ccip-upload-msg'),'✓ '+msg('uploaded','فیش بارگذاری شده: ')+state.receiptName,true);
    if(state.verified)notice(a.find('#ccip-verify-msg'),'✓ شماره موبایل تأیید شده است.',true);
    updateCard();updateVerificationUI();
  }
  function call(action,data,done,btn){
    var fd=new FormData();fd.append('action',action);fd.append('nonce',CCIP.nonce);
    Object.keys(data).forEach(function(k){fd.append(k,data[k]);});
    if(btn)setBusy(btn,true);
    $.ajax({url:CCIP.ajax,type:'POST',data:fd,processData:false,contentType:false,dataType:'json'})
      .done(function(res){done(res && res.success, res && res.data && res.data.message ? res.data.message : msg('badResponse','پاسخ نامعتبر دریافت شد.'),res&&res.data?res.data:{});})
      .fail(function(xhr){
        var msg= (window.CCIP&&CCIP.messages&&CCIP.messages.serverFail)||'ارتباط با سرور ناموفق بود';
        if(xhr.responseJSON&&xhr.responseJSON.data&&xhr.responseJSON.data.message){
          msg=xhr.responseJSON.data.message;
        }else if(xhr.status){
          msg+=' (کد HTTP '+xhr.status+'). گزارش خطا را در هاست بررسی کنید.';
        }
        done(false,msg,{});
      })
      .always(function(){if(btn)setBusy(btn,false);});
  }

  function ccipShowCopy(ok){
    var label=msg('copyOk','کپی شد ✓');
    var error=msg('copyError','کپی ناموفق بود');
    notice(app().find('.ccip-copy-feedback'),ok?label:error,ok);
  }
  $(document).on('click','#ccip-app .ccip-card',function(e){
    if($(e.target).closest('.ccip-card-iban').length)return;
    var card=$(this);
    card.find('input[name="ccip_card"]').prop('checked',true).trigger('change');
    var digits=card.find('.ccip-card-number').text().replace(/\s/g,'');
    copyText(digits).then(ccipShowCopy);
  });
  $(document).on('click','#ccip-app .ccip-card-iban',function(e){
    e.preventDefault();e.stopPropagation();
    var iban=$(this).find('.ccip-iban-value').text().replace(/\s/g,'');
    copyText(iban).then(ccipShowCopy);
  });
  $(document).on('change','#ccip-app input[name="ccip_card"]',function(){state.card=$(this).val();updateCard();});

  $(document).on('input','#ccip-phone',function(){
    if(state.phone!==$(this).val()){
      state.phone=$(this).val();
      state.verified=false;
      $('#ccip-code-wrap').removeClass('is-verified');
      if(CCIP.otpEnabled){notice($('#ccip-verify-msg'),'با تغییر شماره، تأیید قبلی معتبر نیست.',false);}    }
  });

  $(document).on('change','#ccip-receipt',function(){
    var f=this.files && this.files[0];if(!f)return;
    if(f.size>5*1024*1024){notice($('#ccip-upload-msg'),msg('tooBig','حجم فیش بیشتر از ۵ مگابایت است.'),false);return;}
    notice($('#ccip-upload-msg'),msg('uploading','در حال بارگذاری امن فیش...'),true);
    state.receipt='';state.receiptName='';$('#ccip_receipt_token').val('');
    call('ccip_upload_receipt',{receipt:f},function(ok,msg,data){
      if(ok){state.receipt=data.token;state.receiptName=data.name;$('#ccip_receipt_token').val(data.token);notice($('#ccip-upload-msg'),'✓ '+msg,true);}else{notice($('#ccip-upload-msg'),msg,false);}
    });
  });

  $(document).on('click','#ccip-send',function(){
    var btn=$(this),phone=$('#ccip-phone').val();
    state.phone=phone;state.verified=false;
    call('ccip_send_otp',{phone:phone},function(ok,msg){
      notice($('#ccip-send-msg'),msg,ok);
      if(ok){$('#ccip-code-wrap').removeClass('is-hidden');notice($('#ccip-verify-msg'),'کد ارسال شد؛ آن را وارد کنید.',true);$('#ccip-code').trigger('focus');}
    },btn);
  });

  function submitAfterVerification(){
    // Do not submit without card choice, uploaded receipt, and verified phone.
    var a=app();
    var card=a.find('input[name="ccip_card"]:checked');
    var receipt=a.find('#ccip_receipt_token').val();
    if(!card.length || !receipt){
      notice(a.find('#ccip-verify-msg'),'شماره تأیید شد؛ برای ثبت سفارش ابتدا کارت مقصد را انتخاب و فیش را بارگذاری کنید.',true);
      return;
    }
    var form=$('form.checkout');
    if(!form.length || !$('#place_order').length){
      notice(a.find('#ccip-verify-msg'),'شماره تأیید شد. برای تکمیل سفارش روی دکمه ثبت سفارش ووکامرس کلیک کنید.',true);
      return;
    }
    if(state.autoSubmitted) return;
    // Trigger WooCommerce's own validation and checkout submission; no direct order creation.
    state.autoSubmitted=true;
    notice(a.find('#ccip-verify-msg'),'شماره تأیید شد. در حال بررسی اطلاعات و ثبت سفارش...',true);
    $('#place_order').trigger('click');
  }

  $(document.body).on('checkout_error',function(){state.autoSubmitted=false;});

  $(document).on('click','#ccip-verify',function(){
    var btn=$(this),phone=$('#ccip-phone').val(),code=$('#ccip-code').val();
    call('ccip_verify_otp',{phone:phone,code:code},function(ok,msg){
      state.verified=!!ok;notice($('#ccip-verify-msg'),msg,ok);$('#ccip-code-wrap').toggleClass('is-verified',!!ok);
      if(ok){submitAfterVerification();}
    },btn);
  });

  $(document.body).on('updated_checkout',restore);
  $(restore);
})(jQuery);
